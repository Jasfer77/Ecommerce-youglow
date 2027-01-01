<?php

use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\CustomerFeedbackController;
use App\Http\Controllers\SuccessStoryController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [PageController::class, 'login'])->name('login');
    Route::get('/', [PageController::class, 'dashboard'])->middleware('admin.portal')->name('dashboard');
});

// These URLs remain unchanged so the current dashboard JavaScript keeps working.
// They are grouped here because only administrators may use them.
Route::prefix('api')->middleware('admin.portal')->group(function () {
    Route::post('products', [ProductController::class, 'store']);
    Route::get('products/{product}/stock-additions', [ProductController::class, 'stockAdditions']);
    Route::post('products/{product}/stock-additions', [ProductController::class, 'addStock']);
    Route::put('products/{product}', [ProductController::class, 'update']);
    Route::patch('products/{product}/visibility', [ProductController::class, 'visibility']);
    Route::delete('products/{product}', [ProductController::class, 'destroy']);

    Route::get('clients', [MessageController::class, 'clients']);
    Route::post('clients', [MessageController::class, 'storeClient']);

    Route::get('admins', [AdminController::class, 'index']);
    Route::post('admins', [AdminController::class, 'store']);
    Route::put('admins/{admin}', [AdminController::class, 'update']);

    Route::post('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update']);

    Route::get('discounts', [DiscountController::class, 'index']);
    Route::post('discounts', [DiscountController::class, 'store']);
    Route::put('discounts/{discount}', [DiscountController::class, 'update']);
    Route::delete('discounts/{discount}', [DiscountController::class, 'destroy']);

    Route::get('admin-feedback', [CustomerFeedbackController::class, 'adminIndex']);
    Route::post('admin-feedback', [CustomerFeedbackController::class, 'store'])->middleware('throttle:10,1,feedback-upload:');
    Route::patch('admin-feedback/{feedback}', [CustomerFeedbackController::class, 'moderate']);
    Route::delete('admin-feedback/{feedback}', [CustomerFeedbackController::class, 'destroy'])->whereNumber('feedback');
    Route::get('admin-success-stories', [SuccessStoryController::class, 'adminIndex']);
    Route::post('admin-success-stories', [SuccessStoryController::class, 'store'])->middleware('throttle:30,1,success-story-upload:');
    Route::patch('admin-success-stories/publish-selected', [SuccessStoryController::class, 'publishSelected']);
    Route::patch('admin-success-stories/{story}', [SuccessStoryController::class, 'update']);
    Route::patch('admin-success-stories/{story}/publish', [SuccessStoryController::class, 'publish']);
    Route::patch('admin-success-stories/{story}/move', [SuccessStoryController::class, 'move']);
    Route::post('admin-success-stories/{story}/image', [SuccessStoryController::class, 'replace'])->middleware('throttle:30,1,success-story-replace:');
    Route::get('admin-success-stories/{story}/image', [SuccessStoryController::class, 'adminImage'])->name('admin-success-stories.image');
    Route::delete('admin-success-stories/{story}', [SuccessStoryController::class, 'destroy']);
});
