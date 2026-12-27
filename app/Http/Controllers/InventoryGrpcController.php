<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryGrpcController extends Controller
{
    public function getStock(Request $request)
    {
        $productId = $request->input('product_id');

        // البحث عن المنتج في جدول المخزون
        $inventory = Inventory::where('product_id', $productId)->first();

        if (!$inventory) {
            return response()->json([
                'product_id' => $productId,
                'quantity' => 0
            ], 404);
        }

        return response()->json([
            'product_id' => $inventory->product_id,
            'quantity' => $inventory->quantity
        ], 200);
    }

    /**
     * 2. دالة حجز الكمية (ReserveStock) + حماية Race Condition
     * تُنفذ عند محاولة شراء المنتج وتتأكد من توفر الكمية مع قفل الصف لتجنب التضارب.
     */
    public function reserveStock(Request $request)
    {
        $productId = $request->input('product_id');
        $requestedQuantity = $request->input('quantity');

        // استخدام Database Transaction و lockForUpdate لحل مشكلة Race Condition
        try {
            $result = DB::transaction(function () use ($productId, $requestedQuantity) {
                
                // قفل السطر في قاعدة البيانات حتى تنتهي العملية تماماً (يمنع أي طلب آخر من التعديل بنفس اللحظة)
                $inventory = Inventory::where('product_id', $productId)->lockForUpdate()->first();

                if (!$inventory) {
                    return ['success' => false, 'message' => 'المنتج غير موجود في المستودع'];
                }

                // التحقق من حالة الفشل: الكمية غير كافية
                if ($inventory->quantity < $requestedQuantity) {
                    return ['success' => false, 'message' => 'الكمية غير كافية في المستودع'];
                }

                // خصم الكمية المحجوزة
                $inventory->quantity -= $requestedQuantity;
                $inventory->save();

                return ['success' => true, 'message' => 'تم حجز الكمية بنجاح'];
            });

            return response()->json($result, 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false, 
                'message' => 'حدث خطأ أثناء معالجة الحجز: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 3. دالة إرجاع الكمية (RollbackStock)
     * تُستدعى في حال نجح الحجز في المستودع لكن فشل حفظ الطلب في التطبيق الأساسي.
     */
    public function rollbackStock(Request $request)
    {
        $productId = $request->input('product_id');
        $quantityToReturn = $request->input('quantity');

        try {
            DB::transaction(function () use ($productId, $quantityToReturn) {
                $inventory = Inventory::where('product_id', $productId)->lockForUpdate()->first();

                if ($inventory) {
                    // إعادة الكمية إلى المستودع
                    $inventory->quantity += $quantityToReturn;
                    $inventory->save();
                }
            });

            return response()->json(['success' => true], 200);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }


    ///
    public function storeStock(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'unique:inventories,product_id'],
            'quantity'      => ['required', 'integer', 'min:0'],
        ]);

        // تخزين الـ ID والكمية فقط في المستودع
        $inventory = Inventory::create([
            'product_id' => $validated['product_id'],
            'quantity'      => $validated['quantity'],
        ]);

        return response()->json([
            'message' => 'تم حفظ المخزون في خدمة المستودع بنجاح',
            'data'    => $inventory,
        ], 201);
    }

    public function storeStockBatch(Request $request)
    {
        $validated = $request->validate([
            'records' => ['required', 'array', 'min:1', 'max:1000'],
            'records.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'records.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        $now = now();
        $records = array_map(static fn (array $record): array => [
            'product_id' => (int) $record['product_id'],
            'quantity' => (int) $record['quantity'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $validated['records']);
        $productIds = array_column($records, 'product_id');

        $created = DB::transaction(
            static fn (): int => DB::table('inventories')->insertOrIgnore($records)
        );
        $presentProductIds = Inventory::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->pluck('product_id')
            ->map(static fn ($productId): int => (int) $productId)
            ->all();

        $missingProductIds = array_values(array_diff($productIds, $presentProductIds));
        if ($missingProductIds !== []) {
            return response()->json([
                'message' => 'Some inventory records could not be confirmed.',
                'product_ids' => $presentProductIds,
                'missing_product_ids' => $missingProductIds,
            ], 500);
        }

        return response()->json([
            'requested' => count($records),
            'created' => $created,
            'already_present' => count($records) - $created,
            'product_ids' => $presentProductIds,
            'missing_product_ids' => [],
        ]);
    }

    /**
     * تحديث كمية المخزون في المستودع عند تعديل المنتج
     */
    public function updateStock(Request $request, $product_id)
    {
        $inventory = Inventory::where('product_id', $product_id)->firstOrFail();

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
        ]);

       $inventory->quantity = $validated['quantity'];
        $inventory->save();

        return response()->json([
            'message' => 'تم تحديث المخزون في خدمة المستودع بنجاح',
            'data'    => $inventory,
        ], 200);
    }
    public function getBatchStock(Request $request)
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['required', 'integer', 'min:1'],
        ]);

        $productIds = array_map('intval', $validated['product_ids']);
        $quantities = Inventory::whereIn('product_id', $productIds)
            ->pluck('quantity', 'product_id');

        $data = [];
        foreach ($productIds as $productId) {
            $data[$productId] = (int) $quantities->get($productId, 0);
        }

        return response()->json(['data' => $data], 200);
    }
public function destroyStock($product_id)
{
    $inventory = Inventory::where('product_id', $product_id)->first();

    if (!$inventory) {
        return response()->json([
            'message' => 'المخزون غير موجود لهذا المنتج مسبقاً',
        ], 404);
    }

    $inventory->delete();

    return response()->json([
        'message' => 'تم حذف كمية المخزون بنجاح من المستودع',
    ], 200);
}
public function restoreStock(Request $request)
{
    $request->validate([
        'product_id' => 'required|exists:inventories,product_id',
        'quantity'   => 'required|integer|min:1',
    ]);

    $inventory = Inventory::where('product_id', $request->product_id)->first();

    if (!$inventory) {
        return response()->json(['message' => 'المخزون غير موجود لهذا المنتج'], 404);
    }

    // زيادة الكمية في المستودع
    $inventory->increment('quantity', $request->quantity);
    $inventory->save();

    return response()->json([
        'message' => 'تمت استعادة الكمية للمستودع بنجاح',
    ], 200);
}

}
