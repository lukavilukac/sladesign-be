<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/


//admin routes
Route::middleware(['web', 'auth', 'admin'])->prefix('admin')->name('admin.')->group(function() {
    //categories
    Route::prefix('categories')->name('categories.')->group(function() {
        Route::get('new', [\App\Http\Controllers\Admin\CategoryController::class, 'newCategory'])->name('new');
        Route::get('', [\App\Http\Controllers\Admin\CategoryController::class, 'index'])->name('index');
        Route::get('all', [\App\Http\Controllers\Admin\CategoryController::class, 'all'])->name('all');
        Route::get('{id}', [\App\Http\Controllers\Admin\CategoryController::class, 'show'])->name('show');
        Route::post('create', [\App\Http\Controllers\Admin\CategoryController::class, 'create'])->name('create');
        Route::put('{id}/update', [\App\Http\Controllers\Admin\CategoryController::class, 'update'])->name('update');
        Route::patch('order', [\App\Http\Controllers\Admin\CategoryController::class, 'saveOrder'])->name('order');
    });
    //products
    Route::prefix('products')->name('products.')->group(function() {
        Route::get('new', [\App\Http\Controllers\Admin\ProductController::class, 'newProduct'])->name('new');
        Route::get('', [\App\Http\Controllers\Admin\ProductController::class, 'index'])->name('index');
        Route::get('all', [\App\Http\Controllers\Admin\ProductController::class, 'all'])->name('all');
        Route::get('{id}', [\App\Http\Controllers\Admin\ProductController::class, 'show'])->name('show');
        Route::post('create', [\App\Http\Controllers\Admin\ProductController::class, 'create'])->name('create');
        Route::put('{id}/update', [\App\Http\Controllers\Admin\ProductController::class, 'update'])->name('update');
        Route::patch('order', [\App\Http\Controllers\Admin\ProductController::class, 'saveOrder'])->name('order');
        Route::delete('{id}', [\App\Http\Controllers\Admin\ProductController::class, 'delete'])->name('delete');
        Route::patch('{id}/restore', [\App\Http\Controllers\Admin\ProductController::class, 'restore'])->name('restore');
    });
    Route::get('deleted-products', [\App\Http\Controllers\Admin\ProductController::class, 'deleted'])->name('products.deleted');
    //modifier groups
    Route::prefix('modifier-groups')->name('modifier-groups.')->group(function() {
        Route::get('new', [\App\Http\Controllers\Admin\ModifierGroupController::class, 'newModifierGroup'])->name('new');
        Route::get('', [\App\Http\Controllers\Admin\ModifierGroupController::class, 'index'])->name('index');
        Route::get('all', [\App\Http\Controllers\Admin\ModifierGroupController::class, 'all'])->name('all');
        Route::get('{id}', [\App\Http\Controllers\Admin\ModifierGroupController::class, 'show'])->name('show');
        Route::post('create', [\App\Http\Controllers\Admin\ModifierGroupController::class, 'create'])->name('create');
        Route::put('{id}/update', [\App\Http\Controllers\Admin\ModifierGroupController::class, 'update'])->name('update');
    });
    //modifiers
    Route::prefix('modifiers')->name('modifiers.')->group(function() {
        Route::get('new', [\App\Http\Controllers\Admin\ModifierController::class, 'newModifier'])->name('new');
        Route::get('', [\App\Http\Controllers\Admin\ModifierController::class, 'index'])->name('index');
        Route::get('all', [\App\Http\Controllers\Admin\ModifierController::class, 'all'])->name('all');
        Route::get('{id}', [\App\Http\Controllers\Admin\ModifierController::class, 'show'])->name('show');
        Route::post('create', [\App\Http\Controllers\Admin\ModifierController::class, 'create'])->name('create');
        Route::put('{id}/update', [\App\Http\Controllers\Admin\ModifierController::class, 'update'])->name('update');
    });
    //images
    Route::prefix('{entity}/images')->whereIn('entity', ['product', 'category'])->name('images.')->group(function () {
        Route::get('', [\App\Http\Controllers\Admin\ImageController::class, 'index'])->name('index');
        Route::post('upload', [\App\Http\Controllers\Admin\ImageController::class, 'upload'])->name('upload');
        Route::delete('{id}/delete', [\App\Http\Controllers\Admin\ImageController::class, 'delete'])->name('delete');
        Route::get('all', [\App\Http\Controllers\Admin\ImageController::class, 'all'])->name('all');
    });
    Route::get('order-attempts', [\App\Http\Controllers\Admin\OrderHistoryController::class, 'attempts'])->name('order-attempts.index');
    Route::get('order-attempts/{attempt}', [\App\Http\Controllers\Admin\OrderHistoryController::class, 'attempt'])->name('order-attempts.show');
    Route::get('order-attempts/{attempt}/history', [\App\Http\Controllers\Admin\OrderHistoryController::class, 'attemptHistory'])->name('order-attempts.history');
    Route::get('orders/{order}/history', [\App\Http\Controllers\Admin\OrderHistoryController::class, 'orderHistory'])->name('orders.history');
    //orders
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('', [\App\Http\Controllers\Admin\OrderController::class, 'index'])->name('index');
        Route::get('all', [\App\Http\Controllers\Admin\OrderController::class, 'all'])->name('all');
        Route::get('{id}', [\App\Http\Controllers\Admin\OrderController::class, 'show'])->name('show');
        Route::patch('update-status/{orderId}', [\App\Http\Controllers\Admin\OrderController::class, 'updateStatus'])->name('update-order-status')->middleware(\App\Http\Middleware\TrackOrderChange::class);
        Route::patch('{orderId}/tracking-number', [\App\Http\Controllers\Admin\OrderController::class, 'updateTrackingNumber'])->name('update-tracking-number')->middleware(\App\Http\Middleware\TrackOrderChange::class);
        Route::patch('{orderId}/pickup-ready', [\App\Http\Controllers\Admin\OrderController::class, 'updatePickupReady'])->name('update-pickup-ready')->middleware(\App\Http\Middleware\TrackOrderChange::class);
        Route::patch('{orderId}/due-date', [\App\Http\Controllers\Admin\OrderController::class, 'updateDueDate'])->name('update-due-date')->middleware(\App\Http\Middleware\TrackOrderChange::class);
    });
    //analytics
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('', [\App\Http\Controllers\Admin\AnalyticsController::class, 'index'])->name('index');
        Route::post('tags', [\App\Http\Controllers\Admin\AnalyticsController::class, 'createTag'])->name('tags.create');
        Route::delete('tags/{id}', [\App\Http\Controllers\Admin\AnalyticsController::class, 'deleteTag'])->name('tags.delete');
    });
    //visitors
    Route::prefix('visitors')->name('visitors.')->group(function () {
        Route::get('', [\App\Http\Controllers\Admin\VisitorController::class, 'index'])->name('index');
        Route::get('{visitor}', [\App\Http\Controllers\Admin\VisitorController::class, 'show'])->name('show');
        Route::delete('{visitor}', [\App\Http\Controllers\Admin\VisitorController::class, 'delete'])->name('delete');
    });
    Route::get('table-orders', [\App\Http\Controllers\Admin\OrderController::class, 'tableOrders'])->name('tableOrders');
});

require __DIR__.'/auth.php';
