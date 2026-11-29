<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', static function () {
    return redirect()->to(site_url('dashboard'));
});

$routes->get('install', 'InstallController::index');
$routes->post('install/run', 'InstallController::run');
$routes->get('install/run', 'InstallController::run');

$routes->get('login', 'LoginController::index');
$routes->post('loginme', 'LoginController::loginme');
$routes->get('logout', 'LoginController::logout');
$routes->get('forgotPassword', 'LoginController::forgotPassword');
$routes->post('forgotPasswordAjax', 'LoginController::forgotPasswordAjax');
$routes->get('passwordResetMailBased', 'LoginController::passwordResetMailBased');
$routes->post('resetPasswordWithToken', 'LoginController::resetPasswordWithToken');

$routes->get('dashboard', 'DashboardController::index');
$routes->post('siteContext/switch', 'SiteContextController::switch');

/* ---------------------------------------------------------------- masters (list UI + JSON) */
$master = static function (string $uri, string $controller) use ($routes): void {
    $routes->get($uri, $controller . '::index');
    $routes->get($uri . '/list', $controller . '::list');
    $routes->get($uri . '/get/(:num)', $controller . '::get/$1');
    $routes->post($uri . '/save', $controller . '::save');
    $routes->post($uri . '/toggle', $controller . '::toggle');
    $routes->post($uri . '/delete', $controller . '::delete');
};

$master('projects', 'ProjectsController');
$master('locations', 'LocationsController');
$master('siteLocations', 'SiteLocationsController');
$master('states', 'StatesController');
$master('districts', 'DistrictsController');

/* State Master — combined State · District (CSO pattern) */
$routes->get('stateMaster', 'StateMasterController::index');
$routes->get('stateMaster/states/data', 'StateMasterController::statesData');
$routes->post('stateMaster/states', 'StateMasterController::saveState');
$routes->post('stateMaster/states/status', 'StateMasterController::toggleState');
$routes->post('stateMaster/states/delete', 'StateMasterController::deleteState');
$routes->get('stateMaster/districts/data', 'StateMasterController::districtsData');
$routes->post('stateMaster/districts', 'StateMasterController::saveDistrict');
$routes->post('stateMaster/districts/status', 'StateMasterController::toggleDistrict');
$routes->post('stateMaster/districts/delete', 'StateMasterController::deleteDistrict');
$master('units', 'UnitsController');
$master('taxSlabs', 'TaxSlabsController');
$master('hsn', 'HsnController');
$master('itemGroups', 'ItemGroupsController');
$master('items', 'ItemsController');
$master('vendors', 'VendorsController');
$master('customers', 'CustomersController');
$master('contractors', 'ContractorsController');
$master('estimates', 'EstimatesController');
$master('users', 'UsersController');
$master('workOrders', 'WorkOrdersController');
$master('contractorPayments', 'ContractorPaymentsController');
$routes->post('contractorPayments/pay', 'ContractorPaymentsController::pay');
$routes->get('contractorPayments/print/(:num)', 'ContractorPaymentsController::print/$1');
$routes->get('contractorPayments/unpaidKhata', 'ContractorPaymentsController::unpaidKhata');
$master('labourers', 'LabourersController');

/* RERA Project Check + Unit Allotment Book */
$routes->get('reraProjectCheck', 'ReraProjectCheckController::index');
$routes->get('reraProjectCheck/list', 'ReraProjectCheckController::list');
$routes->post('reraProjectCheck/save', 'ReraProjectCheckController::save');
$routes->post('reraProjectCheck/removeAttachment', 'ReraProjectCheckController::removeAttachment');

$routes->get('projectExpense', 'ProjectExpenseController::index');

$routes->get('projectUnits', 'ProjectUnitsController::index');
$routes->get('projectUnits/list', 'ProjectUnitsController::list');
$routes->post('projectUnits/saveUnit', 'ProjectUnitsController::saveUnit');
$routes->post('projectUnits/deleteUnit', 'ProjectUnitsController::deleteUnit');
$routes->post('projectUnits/generate', 'ProjectUnitsController::generate');
$routes->post('projectUnits/saveAllotment', 'ProjectUnitsController::saveAllotment');

$routes->get('geography/states', 'GeographyController::states');
$routes->get('geography/districts/(:num)', 'GeographyController::districts/$1');

/* ---------------------------------------------------------------- inventory vouchers */
$voucher = static function (string $uri, string $controller) use ($routes): void {
    $routes->get($uri, $controller . '::index');
    $routes->match(['get', 'post'], $uri . '/list', $controller . '::list');
    $routes->get($uri . '/get/(:num)', $controller . '::get/$1');
    $routes->get($uri . '/onhand', $controller . '::onhand');
    $routes->post($uri . '/save', $controller . '::save');
    $routes->post($uri . '/delete', $controller . '::delete');
    $routes->post($uri . '/submit', $controller . '::submit');
    $routes->post($uri . '/approve', $controller . '::approve');
    $routes->post($uri . '/postStatus', $controller . '::postStatus');
    $routes->post($uri . '/receive', $controller . '::receive');
    $routes->post($uri . '/attach', $controller . '::attach');
    $routes->post($uri . '/removeAttachment', $controller . '::removeAttachment');
};

$voucher('purchaseOrder', 'PurchaseOrderController');
$voucher('purchaseGrn', 'PurchaseGrnController');
$routes->get('purchaseGrn/poLines/(:num)', 'PurchaseGrnController::poLines/$1');
$voucher('purchaseReturn', 'PurchaseReturnController');
$voucher('stockTransfer', 'StockTransferController');
$voucher('materialIssue', 'MaterialIssueController');
$voucher('materialReturn', 'MaterialReturnController');
$routes->get('materialReturn/issueLines/(:num)', 'MaterialReturnController::issueLines/$1');
$voucher('materialSale', 'MaterialSaleController');
$voucher('materialSaleReturn', 'MaterialSaleReturnController');
$routes->get('materialSaleReturn/saleLines/(:num)', 'MaterialSaleReturnController::saleLines/$1');
$voucher('stockJournal', 'StockJournalController');

$routes->get('truckReceive', 'TruckReceiveController::index');
$routes->get('truckReceive/get/(:num)', 'TruckReceiveController::get/$1');
$routes->get('truckReceive/suggestQty', 'TruckReceiveController::suggestQty');
$routes->post('truckReceive/save', 'TruckReceiveController::save');

$routes->get('stockLedger', 'StockLedgerController::index');
$routes->get('stockLedger/onhand', 'StockLedgerController::onhand');
$routes->get('stockLedger/history', 'StockLedgerController::history');

$routes->get('stockValuation', 'InventoryReportController::stockValuation');
$routes->get('itemConsumption', 'InventoryReportController::itemConsumption');
$routes->get('purchaseRegister', 'InventoryReportController::purchaseRegister');
$routes->get('issueRegister', 'InventoryReportController::issueRegister');
$routes->get('stockInTransit', 'InventoryReportController::stockInTransit');

/* ---------------------------------------------------------------- accounts */
$routes->get('ledgers', 'LedgersController::index');
$routes->get('ledgers/get/(:num)', 'LedgersController::get/$1');
$routes->post('ledgers/save', 'LedgersController::save');

$routes->get('accountReceipt', 'AccountVoucherController::receipt');
$routes->match(['get', 'post'], 'accountReceipt/list', 'AccountVoucherController::receiptList');
$routes->get('accountReceipt/get/(:num)', 'AccountVoucherController::receiptGet/$1');
$routes->post('accountReceipt/save', 'AccountVoucherController::receiptSave');
$routes->post('accountReceipt/cancel', 'AccountVoucherController::receiptCancel');

$routes->get('accountPayment', 'AccountVoucherController::payment');
$routes->match(['get', 'post'], 'accountPayment/list', 'AccountVoucherController::paymentList');
$routes->get('accountPayment/get/(:num)', 'AccountVoucherController::paymentGet/$1');
$routes->get('accountPayment/partyBalance', 'AccountVoucherController::partyBalance');
$routes->post('accountPayment/save', 'AccountVoucherController::paymentSave');
$routes->post('accountPayment/cancel', 'AccountVoucherController::paymentCancel');

$routes->get('accountContra', 'AccountVoucherController::contra');
$routes->match(['get', 'post'], 'accountContra/list', 'AccountVoucherController::contraList');
$routes->get('accountContra/get/(:num)', 'AccountVoucherController::contraGet/$1');
$routes->post('accountContra/save', 'AccountVoucherController::contraSave');
$routes->post('accountContra/cancel', 'AccountVoucherController::contraCancel');

$routes->get('accountJournal', 'AccountVoucherController::journal');
$routes->match(['get', 'post'], 'accountJournal/list', 'AccountVoucherController::journalList');
$routes->get('accountJournal/get/(:num)', 'AccountVoucherController::journalGet/$1');
$routes->post('accountJournal/save', 'AccountVoucherController::journalSave');
$routes->post('accountJournal/cancel', 'AccountVoucherController::journalCancel');

$routes->get('accountBulkReceipt', 'AccountBulkController::receipt');
$routes->post('accountBulkReceipt/save', 'AccountBulkController::receiptSave');
$routes->get('accountBulkPayment', 'AccountBulkController::payment');
$routes->post('accountBulkPayment/save', 'AccountBulkController::paymentSave');

$routes->get('accountDayBook', 'AccountReportController::dayBook');
$routes->get('accountLedger', 'AccountReportController::ledger');
$routes->get('profitLoss', 'AccountReportController::profitLoss');
$routes->get('balanceSheet', 'AccountReportController::balanceSheet');
$routes->get('accountTrialBalance', 'AccountReportController::trialBalance');
$routes->get('cashBankBook', 'AccountReportController::cashBankBook');
$routes->get('creditorsOutstanding', 'AccountReportController::creditorsOutstanding');
$routes->get('debtorsOutstanding', 'AccountReportController::debtorsOutstanding');
$routes->get('paymentRegister', 'AccountReportController::paymentRegister');
$routes->get('receiptRegister', 'AccountReportController::receiptRegister');

/* ---------------------------------------------------------------- labor */
$routes->get('workProgress', 'WorkProgressController::index');
$routes->get('workProgress/list', 'WorkProgressController::list');
$routes->post('workProgress/save', 'WorkProgressController::save');
$routes->post('workProgress/delete', 'WorkProgressController::delete');

$routes->get('laborKhata', 'LaborKhataController::index');
$routes->post('laborKhata/save', 'LaborKhataController::save');
$routes->post('laborKhata/delete', 'LaborKhataController::delete');
$routes->get('laborKhata/unpaid', 'LaborKhataController::unpaid');
$routes->post('laborKhata/setPackStatus', 'LaborKhataController::setPackStatus');

$routes->get('labourMuster', 'LabourMusterController::index');
$routes->post('labourMuster/save', 'LabourMusterController::save');
$routes->post('labourMuster/setStatus', 'LabourMusterController::setStatus');

$routes->get('labourWages', 'LabourWagesController::index');
$routes->post('labourWages/createFromMuster', 'LabourWagesController::createFromMuster');
$routes->post('labourWages/confirm', 'LabourWagesController::confirm');
$routes->get('labourWages/print/(:num)', 'LabourWagesController::print/$1');

$routes->get('temporaryLabourPay', 'TemporaryLabourPayController::index');
$routes->post('temporaryLabourPay/save', 'TemporaryLabourPayController::save');
$routes->post('temporaryLabourPay/cancel', 'TemporaryLabourPayController::cancel');

$routes->get('contractorPortal', 'ContractorPortalController::index');
$routes->get('contractorPortal/entry', 'ContractorPortalController::entry');
$routes->post('contractorPortal/savePeriod', 'ContractorPortalController::savePeriod');
$routes->get('contractorPortal/summary', 'ContractorPortalController::summary');
$routes->get('contractorPortal/payments', 'ContractorPortalController::payments');

/* ---------------------------------------------------------------- settings */
$routes->get('profile', 'ProfileController::index');
$routes->get('changePassword', 'ProfileController::changePassword');
$routes->post('profile/save', 'ProfileController::save');
$routes->post('profile/revokeSession', 'ProfileController::revokeSession');
$routes->post('profile/revokeOtherSessions', 'ProfileController::revokeOtherSessions');
$routes->get('orgSettings', 'OrgSettingsController::index');
$routes->post('orgSettings/save', 'OrgSettingsController::save');
$routes->post('orgSettings/saveSection', 'OrgSettingsController::saveSection');
$routes->post('orgSettings/saveLogo', 'OrgSettingsController::saveLogo');

$routes->get('financialYear', 'FinancialYearController::index');
$routes->post('financialYear/save', 'FinancialYearController::save');
$routes->post('financialYear/activate', 'FinancialYearController::activate');
$routes->post('financialYear/createNext', 'FinancialYearController::createNext');

$routes->get('transactionMaster', 'TransactionMasterController::index');
$routes->post('transactionMaster/save', 'TransactionMasterController::save');
$routes->post('transactionMaster/seedMissing', 'TransactionMasterController::seedMissing');

$routes->get('purchaseEntry', 'PurchaseEntryController::index');
$routes->get('purchaseEntry/get/(:num)', 'PurchaseEntryController::get/$1');
$routes->get('purchaseEntry/unbilled', 'PurchaseEntryController::unbilled');
$routes->post('purchaseEntry/save', 'PurchaseEntryController::save');
$routes->post('purchaseEntry/cancel', 'PurchaseEntryController::cancel');
$routes->get('catalogSeed', 'CatalogSeedController::index');
$routes->post('catalogSeed/apply', 'CatalogSeedController::apply');
$routes->match(['get', 'post'], 'catalogSeed/export', 'CatalogSeedController::export');
$routes->get('menus', 'MenusController::index');
$routes->get('menus/list', 'MenusController::list');
$routes->post('menus/list', 'MenusController::list');
$routes->post('menus/save', 'MenusController::save');
$routes->post('menus/create', 'MenusController::create');
$routes->post('menus/status', 'MenusController::status');
$routes->post('menus/relocate', 'MenusController::relocate');

/* Legacy roles matrix → Role Menu Groups */
$routes->get('roles', 'RolesController::index');
$routes->get('roles/list', 'RolesController::list');
$routes->post('roles/save', 'RolesController::save');

/* ERP-style ACL packs */
$routes->get('roleGroups', 'RoleGroupsController::index');
$routes->get('roleGroups/list', 'RoleGroupsController::list');
$routes->post('roleGroups/detail', 'RoleGroupsController::detail');
$routes->get('roleGroups/detail', 'RoleGroupsController::detail');
$routes->post('roleGroups/save', 'RoleGroupsController::save');
$routes->post('roleGroups/status', 'RoleGroupsController::status');

$routes->get('userMenuAccess', 'UserMenuAccessController::index');
$routes->get('userMenuAccess/data', 'UserMenuAccessController::data');
$routes->post('userMenuAccess/saveUser', 'UserMenuAccessController::saveUser');
$routes->post('userMenuAccess/saveAuto', 'UserMenuAccessController::saveAuto');

/* Dashboard widgets + showroom */
$routes->get('widgets', 'DeskController::widgets');
$routes->get('widgets/data', 'DeskController::widgetsData');
$routes->post('widgets/save', 'DeskController::saveWidgets');
$routes->get('myDashboardLayout', 'DeskController::myDashboardLayout');
$routes->get('myDashboardLayout/data', 'DeskController::myDashboardLayoutData');
$routes->post('myDashboardLayout/save', 'DeskController::saveMyDashboardLayout');
$routes->get('dashboardWidgetKpi', 'DashboardController::widgetKpi');
$routes->post('dashboardWidgetKpi', 'DashboardController::widgetKpi');
