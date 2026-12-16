<?php

use App\Http\Controllers\AuthLoginController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\OrderDeliveryController;
use App\Http\Controllers\OrderImportController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleItemController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\UserAccessController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Authentication Routes
Route::redirect('/', '/Dashboard');
Route::get('/login', [AuthLoginController::class, 'showLoginForm'])->name('login');
Route::post('/logout', [AuthLoginController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/login/secureivs', [AuthLoginController::class, 'redirectToSecureIvs'])->middleware('throttle:10,1')->name('login.secureivs');
Route::get('/login/secureivs/callback', [AuthLoginController::class, 'handleSecureIvsCallback'])->middleware('throttle:10,1')->name('login.secureivs.callback');

Route::middleware('auth')->prefix('sms')->name('sms.')->group(function () {
    Route::get('/', [SmsController::class, 'index'])->name('index');
    Route::post('/', [SmsController::class, 'send'])->middleware('throttle:10,1')->name('send');
});

// Order Import Routes
Route::middleware('auth')->prefix('order-import')->name('order-import.')->group(function () {
    Route::get('/', [OrderImportController::class, 'index'])->name('index');
    Route::post('/upload', [OrderImportController::class, 'upload'])->name('upload');
    Route::post('/customers', [OrderImportController::class, 'customers'])->name('customers');
    Route::post('/ready', [OrderImportController::class, 'importReady'])->name('ready');
    Route::put('/orders/{order}', [OrderImportController::class, 'update'])->name('update');
    Route::get('/files/{file}/pdf', [OrderImportController::class, 'pdf'])->name('pdf');
    Route::get('/files/{file}/csv', [OrderImportController::class, 'csv'])->name('csv');
});

// Payroll / Timesheet Routes
Route::get('/timesheet', [TimesheetController::class, 'index'])->name('timesheet.index');
Route::post('/timesheet/download', [TimesheetController::class, 'download'])->name('timesheet.download');

// Dashboard Routes
Route::get('/Dashboard', [SaleItemController::class, 'datasearch'])->name('saleitems.view');
Route::get('/view', [SaleItemController::class, 'dashboardView'])->name('dashboard.view');

// Data Entry Form Routes
Route::get('/add', [SaleItemController::class, 'add'])->name('saleitems.add');
Route::get('/data-search', [SaleItemController::class, 'datasearch'])->name('saleitems.datasearch');
Route::get('/list-all', [SaleItemController::class, 'listall'])->name('saleitems.list-all');
Route::get('/get-sale-items', [SaleItemController::class, 'getSaleItems'])->name('saleitems.get');
Route::get('/saleitems/datatable', [SaleItemController::class, 'dataTable'])->name('saleitems.datatable');
Route::get('/saleitems/filter-options', [SaleItemController::class, 'filterOptions'])->name('saleitems.filter-options');
Route::post('/autocomplete/search', [SaleItemController::class, 'autocompleteSearch'])->name('autocomplete.search');

// Sale Items CRUD Routes
Route::get('/93WwgVzcc9shQaxnd34c', [SaleItemController::class, 'create'])->name('saleitems.create_raw');
Route::get('/create', [SaleItemController::class, 'create'])->name('saleitems.create');
Route::get('/sale-items', [SaleItemController::class, 'datasearch'])->name('saleitems.index');
Route::post('/home', [SaleItemController::class, 'store']);
Route::post('/zero-sales-days', [SaleItemController::class, 'storeZeroSalesDay'])->name('saleitems.zero-sales.store');
Route::get('/date-get', [SaleItemController::class, 'getLastSubmissionDate']);
Route::get('/{id}/edit', [SaleItemController::class, 'edit']);
Route::put('/{id}', [SaleItemController::class, 'update']);
Route::delete('/{id}', [SaleItemController::class, 'destroy']);

// CSV Download Route
Route::get('/download-csv', 'App\Http\Controllers\CsvController@downloadCsv')->name('download.csv');

// Data Validation Routes
Route::get('/get-customer-details', [CustomerController::class, 'getCustomerDetails'])->name('get_customer_details');
Route::get('/validate-order-id', [SaleItemController::class, 'validateOrderId'])->name('validate_order_id');
Route::get('/get-order-details', [SaleItemController::class, 'getOrderDetails'])->name('get_order_details');
Route::post('/validate-product-id', [ProductController::class, 'checkProduct'])->name('validate_product_id');
Route::get('/get-product-details', [ProductController::class, 'getProductDetails'])->name('get-product-details');
Route::get('/check-product', [ProductController::class, 'check-product'])->name('check-product');

// Graph and Sales Data Routes
Route::get('/sales-data', [ReportController::class, 'getSalesData'])->name('sales.data');
Route::get('/sales-data/{customerId}', [ReportController::class, 'getSalesDataCustomer'])->name('sales.data-customer');
Route::get('/report/products/export', [ReportController::class, 'exportProducts'])->name('report.products.export');
Route::get('/report/{productid}/product', [ReportController::class, 'productIndex'])->name('product.report');

// Report Routes
Route::get('/report', [ReportController::class, 'viewIndex'])->name('report');
Route::get('/Report_view', [ReportController::class, 'reportDashboard'])->name('Report-view');
Route::get('/report/ks', [ReportController::class, 'ksPage'])->name('report.ks');
Route::get('/report/customers/export', [ReportController::class, 'exportCustomers'])->name('report.customers.export');
Route::get('/report/{customerId}', [ReportController::class, 'index'])->name('report-customer');

// ICT Routes
Route::get('/ict', [ReportController::class, 'ict'])->name('ict');
Route::get('/ict-search', [ReportController::class, 'search'])->name('ict.search');
Route::post('/ict/update-quantity', [ReportController::class, 'updateQuantity'])->name('ict.update-quantity');

// Data API Routes
Route::get('/get-sales-by-date', [SaleItemController::class, 'getSalesByDate'])->name('get_sales_by_date');
Route::get('/get-sales-data-report', [ReportController::class, 'getSalesData'])->name('get_sales_Data_Report');
Route::get('/customers/{date}', [ReportController::class, 'getCustomersByDate']);
Route::get('/customer/products-by-date', [ReportController::class, 'customerProductsByDate']);
Route::get('/customer/details', [ReportController::class, 'getCustomerData']);
Route::get('/CustomerReport/details', [ReportController::class, 'getCustomerReportData']);
Route::get('/product/details', [ReportController::class, 'getProductData']);
Route::get('/customer/finaldetails', [ReportController::class, 'getCustomerfinalData']);
Route::get('/product/finaldetails', [ReportController::class, 'getProductfinalData']);

// CRM and KS Status Update Routes
Route::post('/update-crm-status', [ReportController::class, 'markCrmExists']);
Route::post('/update-ks-status', [ReportController::class, 'updateKsStatus'])->name('update.ks.status');
Route::post('/update-crm-id', [ReportController::class, 'updateCrmId']);
Route::post('/get-latest-crm-id', [ReportController::class, 'getLatestCrmId']);

// Order Delivery Routes
$orderDeliveryMiddleware = config('shop.enforce_order_access')
    ? ['auth', 'service:orders']
    : [];

Route::prefix('order-delivery')->middleware($orderDeliveryMiddleware)->group(function () {
    Route::get('/', [OrderDeliveryController::class, 'index'])->name('order-delivery.index');
    Route::get('/mobile-global', [OrderDeliveryController::class, 'mobileGlobal'])->name('order-delivery.mobile-global');
    Route::get('/global-latest-scan', [OrderDeliveryController::class, 'globalLatestScan'])->name('order-delivery.global-latest-scan');
    Route::post('/import', [OrderDeliveryController::class, 'import'])->name('order-delivery.import');
    Route::post('/scan', [OrderDeliveryController::class, 'scan'])->name('order-delivery.scan');
    Route::post('/view-product', [OrderDeliveryController::class, 'viewProduct'])->name('order-delivery.view-product');
    Route::post('/update-units', [OrderDeliveryController::class, 'updateUnits'])->name('order-delivery.update-units');
    Route::post('/update-exact', [OrderDeliveryController::class, 'updateUnitsExact'])->name('order-delivery.update-exact');
    Route::post('/match-order', [OrderDeliveryController::class, 'updateUnitsToMatchOrder'])->name('order-delivery.match-order');
    Route::post('/update-price', [OrderDeliveryController::class, 'updateProductPrice'])->name('order-delivery.update-price');
    Route::post('/delete-scan', [OrderDeliveryController::class, 'deleteScan'])->name('order-delivery.delete-scan');
    Route::post('/close', [OrderDeliveryController::class, 'closeOrder'])->name('order-delivery.close');
    Route::post('/reopen', [OrderDeliveryController::class, 'reopenOrder'])->name('order-delivery.reopen');
    Route::post('/update-ean', [OrderDeliveryController::class, 'updateEan'])->name('order-delivery.update-ean');
    Route::post('/update-session-info', [OrderDeliveryController::class, 'updateSessionInfo'])->name('order-delivery.update-session-info');
    Route::get('/{orderId}/mobile', [OrderDeliveryController::class, 'mobile'])->name('order-delivery.mobile');
    Route::get('/{orderId}/sync', [OrderDeliveryController::class, 'sync'])->name('order-delivery.sync');
    Route::get('/{orderId}/latest-scan', [OrderDeliveryController::class, 'latestScanState'])->name('order-delivery.latest-scan');
    Route::get('/{orderId}', [OrderDeliveryController::class, 'show'])->name('order-delivery.show');
    Route::delete('/{orderId}', [OrderDeliveryController::class, 'deleteOrder'])->name('order-delivery.delete');
});

Route::prefix('admin/users')->middleware(['auth', 'admin'])->name('admin.users.')->group(function () {
    Route::get('/', [UserAccessController::class, 'index'])->name('index');
    Route::post('/', [UserAccessController::class, 'store'])->name('store');
    Route::put('/{user}', [UserAccessController::class, 'update'])->name('update');
    Route::delete('/{user}', [UserAccessController::class, 'destroy'])->name('destroy');
});

Route::get('/home', [HomeController::class, 'index'])->name('home');

// Master Data Management Routes (Customers, Products, Sales Records, Orders)
Route::prefix('admin/master-data')->name('master.')->group(function () {
    Route::get('/', [MasterDataController::class, 'index'])->name('index');
    Route::post('/customer/update', [MasterDataController::class, 'updateCustomer'])->name('customer.update');
    Route::post('/product/update', [MasterDataController::class, 'updateProduct'])->name('product.update');
    Route::post('/sale/update', [MasterDataController::class, 'updateSaleRecord'])->name('sale.update');
    Route::post('/order/adjust', [MasterDataController::class, 'adjustOrderItem'])->name('order.adjust');
    Route::post('/order/delete', [MasterDataController::class, 'deleteOrderItem'])->name('order.delete');
});

// Redirect /reports (plural) to /report (singular)
Route::redirect('/reports', '/report');
