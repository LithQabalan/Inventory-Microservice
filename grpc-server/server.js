const fs = require("fs");
const path = require("path");
const grpc = require("@grpc/grpc-js");
const protoLoader = require("@grpc/proto-loader");
const mysql = require("mysql2/promise");
const { v4: uuidv4 } = require("uuid");

const PROTO_PATH = path.resolve(__dirname, "../proto/inventory.proto");
const LOG_FILE = path.resolve(__dirname, "../storage/logs/laravel.log");
const GRPC_HOST = process.env.GRPC_HOST || "0.0.0.0:50051";

const dbConfig = {
  host: process.env.INV_DB_HOST || "127.0.0.1",
  port: Number(process.env.INV_DB_PORT || 3309),
  user: process.env.INV_DB_USER || "root",
  password: process.env.INV_DB_PASSWORD || "root",
  database: process.env.INV_DB_NAME || "inventory_db2",
  allowPublicKeyRetrieval: true,
};

const pool = mysql.createPool({
  ...dbConfig,
  waitForConnections: true,
  connectionLimit: 10,
});

function extractTraceId(call) {
  const meta = call.metadata.get("x-trace-id");
  if (Array.isArray(meta) && meta.length > 0 && String(meta[0]).trim() !== "") {
    return String(meta[0]).trim();
  }
  return uuidv4();
}

function writeTraceLog(rpcMethod, traceId, parametersSent, outputReturned, status) {
  const now = new Date();
  const pad = (n, len = 2) => String(n).padStart(len, "0");
  const timestamp =
    `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ` +
    `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}.${pad(now.getMilliseconds(), 3)}`;

  const payload = {
    timestamp,
    trace_id: traceId,
    service: "INVENTORY-SERVICE (gRPC Server)",
    protocol: "gRPC / Protobuf",
    rpc_method: rpcMethod,
    parameters_sent: parametersSent,
    output_returned: outputReturned,
    status,
  };

  const entry = `[${timestamp}] local.INFO: TRACE_JSON::\n${JSON.stringify(payload, null, 4)}\n`;
  fs.mkdirSync(path.dirname(LOG_FILE), { recursive: true });
  fs.appendFileSync(LOG_FILE, entry, "utf8");
}

async function getStock(call, callback) {
  const traceId = extractTraceId(call);
  const productId = Number(call.request.product_id || 0);

  try {
    const [rows] = await pool.execute(
      "SELECT product_id, quantity FROM inventories WHERE product_id = ? LIMIT 1",
      [productId]
    );
    const quantity = rows.length > 0 ? Number(rows[0].quantity) : 0;
    const output = { product_id: productId, quantity };

    writeTraceLog("GetStock", traceId, { product_id: productId }, output, "Stock fetched via gRPC");
    callback(null, output);
  } catch (err) {
    writeTraceLog("GetStock", traceId, { product_id: productId }, { error: err.message }, "GetStock DB error");
    callback({ code: grpc.status.INTERNAL, message: err.message });
  }
}

async function reserveStock(call, callback) {
  const traceId = extractTraceId(call);
  const productId = Number(call.request.product_id || 0);
  const requestedQty = Number(call.request.quantity || 0);
  const conn = await pool.getConnection();

  try {
    await conn.beginTransaction();
    const [rows] = await conn.execute(
      "SELECT id, quantity FROM inventories WHERE product_id = ? FOR UPDATE",
      [productId]
    );

    let result;
    if (rows.length === 0) {
      result = { success: false, message: "المنتج غير موجود في المستودع" };
    } else if (Number(rows[0].quantity) < requestedQty) {
      result = { success: false, message: "الكمية غير كافية في المستودع" };
    } else {
      const nextQty = Number(rows[0].quantity) - requestedQty;
      await conn.execute(
        "UPDATE inventories SET quantity = ?, updated_at = NOW() WHERE id = ?",
        [nextQty, rows[0].id]
      );
      result = { success: true, message: "تم حجز الكمية بنجاح" };
    }

    await conn.commit();
    writeTraceLog(
      "ReserveStock",
      traceId,
      { product_id: productId, quantity: requestedQty },
      result,
      result.success ? "Stock reserved via gRPC" : "Reservation rejected via gRPC"
    );
    callback(null, result);
  } catch (err) {
    await conn.rollback();
    writeTraceLog(
      "ReserveStock",
      traceId,
      { product_id: productId, quantity: requestedQty },
      { error: err.message },
      "ReserveStock transaction error"
    );
    callback({ code: grpc.status.INTERNAL, message: err.message });
  } finally {
    conn.release();
  }
}

async function rollbackStock(call, callback) {
  const traceId = extractTraceId(call);
  const productId = Number(call.request.product_id || 0);
  const qtyToReturn = Number(call.request.quantity || 0);
  const conn = await pool.getConnection();

  try {
    await conn.beginTransaction();
    const [rows] = await conn.execute(
      "SELECT id, quantity FROM inventories WHERE product_id = ? FOR UPDATE",
      [productId]
    );

    if (rows.length > 0) {
      const nextQty = Number(rows[0].quantity) + qtyToReturn;
      await conn.execute(
        "UPDATE inventories SET quantity = ?, updated_at = NOW() WHERE id = ?",
        [nextQty, rows[0].id]
      );
    }

    await conn.commit();
    const output = { success: true };
    writeTraceLog("RollbackStock", traceId, { product_id: productId, quantity: qtyToReturn }, output, "Stock rolled back via gRPC");
    callback(null, output);
  } catch (err) {
    await conn.rollback();
    writeTraceLog("RollbackStock", traceId, { product_id: productId, quantity: qtyToReturn }, { success: false, error: err.message }, "RollbackStock error");
    callback({ code: grpc.status.INTERNAL, message: err.message });
  } finally {
    conn.release();
  }
}

const packageDefinition = protoLoader.loadSync(PROTO_PATH, {
  keepCase: true,
  longs: String,
  enums: String,
  defaults: true,
  oneofs: true,
});

const protoDescriptor = grpc.loadPackageDefinition(packageDefinition);
const inventoryService = protoDescriptor.inventory.InventoryService;

const server = new grpc.Server();
server.addService(inventoryService.service, {
  GetStock: getStock,
  ReserveStock: reserveStock,
  RollbackStock: rollbackStock,
});

server.bindAsync(GRPC_HOST, grpc.ServerCredentials.createInsecure(), (err, port) => {
  if (err) {
    console.error("Failed to bind gRPC server:", err);
    process.exit(1);
  }
  console.log(`Inventory gRPC Server running at ${GRPC_HOST} (port ${port})`);
});