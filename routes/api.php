<?php


use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InventoryGrpcController;


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
Route::post('/inventory/get-stock', [InventoryGrpcController::class, 'getStock']);
Route::post('/inventory/reserve', [InventoryGrpcController::class, 'reserveStock']);
Route::post('/inventory/rollback', [InventoryGrpcController::class, 'rollbackStock']);

Route::post('/inventory/stock', [InventoryGrpcController::class, 'storeStock']);       // لإنشاء مخزون للمنتج الجديد
Route::post('/inventory/stock/batch', [InventoryGrpcController::class, 'storeStockBatch']);
Route::put('/inventory/stock/{product_id}', [InventoryGrpcController::class, 'updateStock']);
Route::post('/inventory/batch', [InventoryGrpcController::class, 'getBatchStock']);
Route::delete('/inventory/stock/{product_id}', [InventoryGrpcController::class, 'destroyStock']);

Route::post('/inventory/restore', [InventoryGrpcController::class, 'restoreStock']);