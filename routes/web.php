<?php

use App\Http\Controllers\AmcController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StaffAppController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StockController;
use App\Services\ShopImage;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('otp', [AuthController::class, 'otp']);
        Route::post('otp/verify', [AuthController::class, 'verify']);
    });

    // Customer pages, opened from links on WhatsApp.
    Route::prefix('public')->group(function () {
        Route::get('bill/{token}/photos/{photo}', [PublicController::class, 'photo'])->whereNumber('photo');
        Route::middleware('throttle:60,1')->group(function () {
            Route::get('booking', [PublicController::class, 'booking']);
            Route::post('booking', [PublicController::class, 'book']);
            Route::get('bill/{token}', [PublicController::class, 'bill']);
            Route::get('bill/{token}/pdf', [PublicController::class, 'pdf']);
            Route::post('bill/{token}/rate', [PublicController::class, 'rate']);
            Route::post('bill/{token}/review-click', [PublicController::class, 'reviewClick']);
        });
    });

    Route::middleware(['auth', 'branch'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('password', [AuthController::class, 'password']);
        Route::post('branch', [AuthController::class, 'branch']);

        // Shared by CRM and staff app. JobController limits washers to their own jobs.
        Route::get('lookup/vehicle', [JobController::class, 'lookup']);
        Route::get('services', [JobController::class, 'services']);
        Route::post('jobs', [JobController::class, 'store']);
        Route::get('jobs/{job}', [JobController::class, 'show']);
        Route::post('jobs/{job}/stage', [JobController::class, 'stage']);
        Route::post('jobs/{job}/checklist', [JobController::class, 'checklist']);
        Route::put('jobs/{job}/products', [JobController::class, 'products']);
        Route::post('jobs/{job}/photos', [PhotoController::class, 'job']);
        Route::post('jobs/{job}/send-photos', [JobController::class, 'sendPhotos']);
        Route::get('photos/{photo}', [PhotoController::class, 'show']);
        Route::delete('photos/{photo}', [PhotoController::class, 'destroy']);
        Route::post('messages/{message}/sent', [MessageController::class, 'sent']);

        Route::prefix('staff-app')->group(function () {
            Route::get('home', [StaffAppController::class, 'home']);
            Route::get('jobs', [StaffAppController::class, 'jobs']);
            Route::get('attendance', [StaffAppController::class, 'attendance']);
            Route::post('attendance', [StaffAppController::class, 'mark']);
            Route::get('earnings', [StaffAppController::class, 'earnings']);
            Route::post('requests', [StaffAppController::class, 'request']);
            Route::get('amc/{visit}', [StaffAppController::class, 'amcVisit']);
            Route::post('amc/{visit}/photos', [PhotoController::class, 'amc']);
            Route::post('amc/{visit}/done', [StaffAppController::class, 'amcDone']);
        });
        Route::get('attendance/{attendance}/selfie/{dir}', [StaffAppController::class, 'selfie'])->whereIn('dir', ['in', 'out']);

        Route::get('tickets', [SettingController::class, 'tickets']);
        Route::post('tickets', [SettingController::class, 'openTicket']);
        Route::post('tickets/{ticket}', [SettingController::class, 'replyTicket']);

        Route::get('dashboard', [DashboardController::class, 'index'])->middleware('area:dashboard');

        Route::middleware('area:jobs')->group(function () {
            Route::get('alerts', [DashboardController::class, 'alerts']);
            Route::get('search', [DashboardController::class, 'search']);
            Route::get('board', [JobController::class, 'board']);
            Route::get('staff-options', [StaffController::class, 'options']);
            Route::put('jobs/{job}/prices', [JobController::class, 'prices']);
            Route::put('jobs/{job}', [JobController::class, 'update']);
            Route::get('messages', [MessageController::class, 'index']);
            Route::post('messages/{message}/retry', [MessageController::class, 'retry']);
            Route::post('messages/{message}/skip', [MessageController::class, 'skip']);
        });
        Route::middleware('area:appointments')->group(function () {
            Route::get('appointments', [AppointmentController::class, 'index']);
            Route::post('appointments', [AppointmentController::class, 'store']);
            Route::put('appointments/{appointment}', [AppointmentController::class, 'update']);
            Route::post('vehicles/{vehicle}/remind', [AppointmentController::class, 'remind']);
        });
        Route::middleware('area:customers')->group(function () {
            Route::get('customers', [CustomerController::class, 'index']);
            Route::post('customers', [CustomerController::class, 'store']);
            Route::post('customers/import', [CustomerController::class, 'import']);
            Route::post('customers/broadcast', [CustomerController::class, 'broadcast'])->middleware('area:staff');
            Route::get('customers/{customer}', [CustomerController::class, 'show']);
            Route::put('customers/{customer}', [CustomerController::class, 'update']);
            Route::post('customers/{customer}/vehicles', [CustomerController::class, 'vehicle']);
        });
        Route::middleware('area:packages')->group(function () {
            Route::get('packages', [PackageController::class, 'index']);
            Route::post('packages/sell', [PackageController::class, 'sell']);
            Route::post('packages', [PackageController::class, 'save'])->middleware('area:staff');
            Route::put('packages/{package}', [PackageController::class, 'save'])->middleware('area:staff');
        });
        Route::middleware('area:amc')->group(function () {
            Route::get('amc', [AmcController::class, 'index']);
            Route::post('amc', [AmcController::class, 'store']);
            Route::get('amc/{contract}', [AmcController::class, 'show']);
            Route::put('amc/{contract}', [AmcController::class, 'update']);
            Route::post('amc/{contract}/invoice', [AmcController::class, 'invoice']);
            Route::get('amc/{contract}/report', [AmcController::class, 'report']);
            Route::put('amc-visits/{visit}', [AmcController::class, 'visit']);
        });
        Route::middleware('area:billing')->group(function () {
            Route::get('invoices', [BillingController::class, 'index']);
            Route::post('invoices', [BillingController::class, 'store']);
            Route::get('invoices/{invoice}', [BillingController::class, 'show']);
            Route::post('invoices/{invoice}/pay', [BillingController::class, 'pay']);
            Route::post('invoices/{invoice}/discount', [BillingController::class, 'discount']);
            Route::post('invoices/{invoice}/send', [BillingController::class, 'send']);
            Route::get('invoices/{invoice}/pdf', [BillingController::class, 'pdf']);
        });
        Route::middleware('area:stock')->group(function () {
            Route::get('stock', [StockController::class, 'index']);
            Route::post('stock/items', [StockController::class, 'save']);
            Route::put('stock/items/{item}', [StockController::class, 'save']);
            Route::post('stock/purchase', [StockController::class, 'purchase']);
            Route::post('expenses', [StockController::class, 'expense']);
            Route::delete('expenses/{expense}', [StockController::class, 'deleteExpense']);
        });
        Route::middleware('area:staff')->group(function () {
            Route::get('staff', [StaffController::class, 'index']);
            Route::post('staff', [StaffController::class, 'save']);
            Route::put('staff/{user}', [StaffController::class, 'save']);
            Route::get('staff/{user}/salary', [StaffController::class, 'salary']);
            Route::post('staff-requests/{staffRequest}', [StaffController::class, 'decide']);
            Route::get('salary-sheet', [StaffController::class, 'sheet']);
        });
        Route::middleware('area:reports')->group(function () {
            Route::get('reports', [ReportController::class, 'index']);
            Route::get('reports/{key}/{format}', [ReportController::class, 'download'])->whereIn('format', ['xlsx', 'pdf']);
        });
        Route::middleware('area:settings')->group(function () {
            Route::get('settings', [SettingController::class, 'index']);
            Route::post('settings/clear-demo', [SettingController::class, 'clearDemo']);
            Route::match(['post', 'delete'], 'settings/image/{kind}', [SettingController::class, 'image'])->whereIn('kind', ShopImage::KINDS);
            Route::put('settings', [SettingController::class, 'update']);
            Route::post('branches', [SettingController::class, 'branch']);
            Route::put('branches/{branch}', [SettingController::class, 'branch']);
        });
    });
});

Route::get('shop/{file}', [PublicController::class, 'image'])->whereIn('file', ['logo.png', 'photo.jpg', 'logo-wide.jpg', 'photo-wide.jpg']);
Route::get('manifest.webmanifest', [PublicController::class, 'manifest']);

// Everything else is the React app. "login" is named because Laravel's auth looks for it.
Route::view('login', 'app')->name('login');
Route::view('{any?}', 'app')->where('any', '^(?!api/|build/|up$).*');
