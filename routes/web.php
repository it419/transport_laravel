<?php

use App\Http\Controllers\Documents\ExportDocuments;
use App\Http\Controllers\Documents\ShowIssueFile;
use App\Http\Controllers\Fuel\ConsumptionCsv;
use App\Http\Controllers\Fuel\Voucher;
use App\Http\Controllers\Gps\HistoryKml;
use App\Http\Controllers\Gps\ReportCsv;
use App\Http\Controllers\Interview\ExportCandidates;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\Logs\ExportLog;
use App\Http\Controllers\Logs\ExportTimeline;
use App\Http\Controllers\Maps\VehicleRoutesCsv;
use App\Http\Controllers\Notice\ExportCsv;
use App\Http\Controllers\Parking\ExportStatus;
use App\Http\Controllers\Parking\ShowReportPhoto;
use App\Http\Controllers\ServiceSchedule\ExportDueList;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\Strike\ShowDocument;
use App\Http\Controllers\Tour\PrintReport;
use App\Http\Middleware\RecordModuleVisit;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordLogin;
use App\Livewire\Documents\DocumentPage;
use App\Livewire\Documents\IssuedPage;
use App\Livewire\Formats\FormatForm;
use App\Livewire\Formats\FormatList;
use App\Livewire\Formats\FormatShow;
use App\Livewire\Fuel\Consumption;
use App\Livewire\Fuel\EntryForm;
use App\Livewire\Fuel\EntryList;
use App\Livewire\Fuel\Mileage;
use App\Livewire\Fuel\StationForm;
use App\Livewire\Fuel\StationList;
use App\Livewire\Gps\AccessForm;
use App\Livewire\Gps\AccessList;
use App\Livewire\Gps\History;
use App\Livewire\Gps\Live;
use App\Livewire\Gps\Report;
use App\Livewire\Gps\Track;
use App\Livewire\Home;
use App\Livewire\Interview\CandidateForm;
use App\Livewire\Interview\CandidateList;
use App\Livewire\Interview\CandidateShow;
use App\Livewire\Logs\LogList;
use App\Livewire\Logs\VehicleTimeline;
use App\Livewire\Maps\Heatmap;
use App\Livewire\Maps\RouteMap;
use App\Livewire\Maps\VehicleMap;
use App\Livewire\Material\CatalogForm;
use App\Livewire\Material\CatalogList;
use App\Livewire\Notice\NoticeForm;
use App\Livewire\Notice\NoticeList;
use App\Livewire\Notice\NoticeShow;
use App\Livewire\Notification\AttachmentForm;
use App\Livewire\Notification\BulkLog;
use App\Livewire\Notification\BulkMessageForm;
use App\Livewire\Notification\BulkStatus;
use App\Livewire\Notification\NotificationForm;
use App\Livewire\Notification\NotificationList;
use App\Livewire\Notification\NotificationSeen;
use App\Livewire\Notification\RoleMessageForm;
use App\Livewire\Parking\AssignmentForm;
use App\Livewire\Parking\AssignmentList;
use App\Livewire\Parking\LocationForm;
use App\Livewire\Parking\LocationList;
use App\Livewire\Parking\ReportList;
use App\Livewire\Parking\ReportShow;
use App\Livewire\Parking\StatusPage;
use App\Livewire\Parking\VehiclePage;
use App\Livewire\RouteAssign\RouteForm;
use App\Livewire\RouteAssign\RouteList;
use App\Livewire\RouteAssign\RouteShow;
use App\Livewire\RouteAssign\Unassigned;
use App\Livewire\ServiceSchedule\DueList;
use App\Livewire\ServiceSchedule\SchedulePage;
use App\Livewire\Shell\HomePage;
use App\Livewire\Shell\ManagementPage;
use App\Livewire\Software\AcademyDevices;
use App\Livewire\Software\BankForm;
use App\Livewire\Software\BankList;
use App\Livewire\Software\BrokerForm;
use App\Livewire\Software\BrokerList;
use App\Livewire\Software\RoleForm;
use App\Livewire\Software\RoleList;
use App\Livewire\Software\ShiftTimings;
use App\Livewire\StaffVan\StaffVanForm;
use App\Livewire\StaffVan\StaffVanList;
use App\Livewire\StaffVan\StaffVanShow;
use App\Livewire\Strike\StrikeForm;
use App\Livewire\Strike\StrikeList;
use App\Livewire\Strike\StrikeShow;
use App\Livewire\Telecalling\CallForm;
use App\Livewire\Telecalling\CallList;
use App\Livewire\Telecalling\CallShow;
use App\Livewire\Tour\TourForm;
use App\Livewire\Tour\TourList;
use App\Livewire\Tour\TourShow;
use App\Livewire\UiKit;
use Illuminate\Support\Facades\Route;

// Route ids: 1 to 10 digits, so an id too large for a number is a 404, not an error (Software review I1).
Route::patterns(array_fill_keys(['assignment', 'candidate', 'format', 'id', 'issue', 'location', 'report', 'row', 'settlement', 'staff', 'vehicle', 'device', 'tour', 'call', 'station', 'entry', 'route', 'notice', 'notification', 'batch'], '[1-9][0-9]{0,9}'));

Route::middleware('guest')->group(function () {
    Route::livewire('/login', Login::class)->name('login');
    // Password sign-in: not linked from /login, the address is given to admins (any active staff can use it).
    Route::livewire('/login/password', PasswordLogin::class)->name('login.password');
});

// Entry from CI3 (spec §7): works whether or not someone is already signed in here.
Route::get('/sso/consume', [SsoController::class, 'consume'])->name('sso.consume');
// End of a logout started in CI3: works for guests too, so the chain never stalls.
Route::get('/sso/logout', [SsoController::class, 'logout'])->name('sso.logout');

// RecordModuleVisit: counts management visits for Home's "Your modules" (after auth, so only signed-in staff)
Route::middleware(['auth', RecordModuleVisit::class])->group(function () {
    Route::livewire('/', HomePage::class)->name('home');
    Route::livewire('/dashboard', Home::class)->name('dashboard');
    Route::livewire('/managements/{management}', ManagementPage::class)->name('managements.show');
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::get('/sso/to-legacy', [SsoController::class, 'toLegacy'])->name('sso.to-legacy');

    // Service Schedule (ported from CI3 ServiceSchedule, docs/superpowers/plans/2026-11-12-service-schedule.md)
    Route::prefix('service-schedule')->name('service.')->group(function () {
        Route::livewire('/', SchedulePage::class)->name('schedule');
        Route::livewire('/due/{type}', DueList::class)->whereIn('type', ['service', 'greasing', 'washing'])->name('due');
        Route::get('/due/{type}/export', ExportDueList::class)->whereIn('type', ['service', 'greasing', 'washing'])->name('export');
    });

    // Log Management (ported from CI3 Log, docs/superpowers/plans/2026-11-14-log-management.md)
    Route::prefix('logs')->name('logs.')->group(function () {
        Route::livewire('/vehicles/{vehicle}', VehicleTimeline::class)->name('timeline');
        Route::get('/vehicles/{vehicle}/export', ExportTimeline::class)->name('timeline.export');
        Route::get('/{kind}/export', ExportLog::class)->whereIn('kind', ['vehicles', 'staff', 'stoppages', 'discontinued'])->name('export');
        Route::livewire('/{kind}', LogList::class)->whereIn('kind', ['vehicles', 'staff', 'stoppages', 'discontinued'])->name('index');
    });

    // Document Management (ported from CI3 Document, docs/superpowers/plans/2026-11-14-document-management.md)
    Route::prefix('documents')->name('documents.')->group(function () {
        Route::livewire('/', DocumentPage::class)->name('index');
        Route::livewire('/issued', IssuedPage::class)->name('issued');
        Route::get('/export', ExportDocuments::class)->name('export');
        Route::get('/issues/{issue}/file', [ShowIssueFile::class, 'issue'])->name('file');
        Route::get('/records/{row}/file', [ShowIssueFile::class, 'row'])->name('row-file');
    });

    // Vehicle Parking (ported from CI3 Vehicleparking + Parkinglocation, docs/superpowers/plans/2026-11-14-vehicle-parking.md)
    Route::prefix('parking')->name('parking.')->group(function () {
        Route::livewire('/locations', LocationList::class)->name('locations.index');
        Route::livewire('/locations/create', LocationForm::class)->name('locations.create');
        Route::livewire('/locations/{location}/edit', LocationForm::class)->name('locations.edit');
        Route::livewire('/assignments', AssignmentList::class)->name('assignments.index');
        Route::livewire('/assignments/create', AssignmentForm::class)->name('assignments.create');
        Route::livewire('/assignments/{assignment}/edit', AssignmentForm::class)->name('assignments.edit');
        Route::livewire('/status', StatusPage::class)->name('status');
        Route::get('/status/export', ExportStatus::class)->name('status.export');
        Route::livewire('/vehicles/{vehicle}', VehiclePage::class)->name('vehicle');
        Route::livewire('/reports', ReportList::class)->name('reports.index');
        Route::livewire('/reports/{report}', ReportShow::class)->name('reports.show');
        Route::get('/reports/{report}/photo', ShowReportPhoto::class)->name('reports.photo');
    });

    // Strike & Settlement (ported from CI3 Strikesettlement, docs/superpowers/plans/2026-11-12-strike-settlement.md)
    Route::prefix('strike-settlement')->name('strike.')->group(function () {
        Route::livewire('/', StrikeList::class)->name('index');
        Route::livewire('/create', StrikeForm::class)->name('create');
        Route::livewire('/{settlement}/edit', StrikeForm::class)->name('edit');
        Route::livewire('/{settlement}', StrikeShow::class)->name('show');
        Route::get('/{settlement}/{file}', ShowDocument::class)
            ->whereIn('file', ['document', 'settlement-document'])->name('document');
    });

    // Route Assign Management (ported from CI3 Vehicleroute, docs/superpowers/plans/2026-11-20-route-assign.md)
    Route::prefix('route-assign')->name('routeassign.')->group(function () {
        Route::livewire('/', RouteList::class)->name('index');
        Route::livewire('/create', RouteForm::class)->name('create');
        Route::livewire('/unassigned', Unassigned::class)->name('unassigned');
        Route::livewire('/{route}/edit', RouteForm::class)->name('edit');
        Route::livewire('/{route}', RouteShow::class)->name('show');
        Route::get('/{route}/document', App\Http\Controllers\RouteAssign\ShowDocument::class)->name('document');
    });

    // Issue Notice (ported from CI3 Issuenotice, docs/superpowers/plans/2026-11-20-issue-notice.md)
    Route::prefix('notices')->name('notice.')->group(function () {
        Route::livewire('/', NoticeList::class)->name('index');
        Route::livewire('/create', NoticeForm::class)->name('create');
        Route::get('/export.csv', ExportCsv::class)->name('export');
        Route::livewire('/{notice}/edit', NoticeForm::class)->name('edit');
        Route::livewire('/{notice}', NoticeShow::class)->name('show');
        Route::get('/{notice}/document', App\Http\Controllers\Notice\ShowDocument::class)->name('document');
    });

    // Notification Management (ported from CI3 Notification, docs/superpowers/plans/2026-11-23-notification-management.md)
    Route::prefix('notifications')->name('notification.')->group(function () {
        Route::livewire('/', NotificationList::class)->name('index');
        Route::livewire('/create', NotificationForm::class)->name('create');
        Route::livewire('/{notification}/edit', NotificationForm::class)->name('edit');
        Route::livewire('/{notification}/seen', NotificationSeen::class)->name('seen');
        Route::get('/{notification}/document', App\Http\Controllers\Notification\ShowDocument::class)->name('document');
        Route::livewire('/whatsapp', RoleMessageForm::class)->name('whatsapp');
        Route::livewire('/attachment', AttachmentForm::class)->name('attachment');
        Route::livewire('/bulk', BulkMessageForm::class)->name('bulk.create');
        Route::livewire('/bulk/log', BulkLog::class)->name('bulk.log');
        Route::livewire('/bulk/{batch}', BulkStatus::class)->name('bulk.status');
    });

    // Staff in Van (ported from CI3 Staffvan, docs/superpowers/plans/2026-11-23-staff-in-van.md)
    Route::prefix('staff-in-van')->name('staffvan.')->group(function () {
        Route::livewire('/', StaffVanList::class)->name('index');
        Route::livewire('/create', StaffVanForm::class)->name('create');
        Route::get('/export.csv', App\Http\Controllers\StaffVan\ExportCsv::class)->name('export');
        Route::get('/report', App\Http\Controllers\StaffVan\PrintReport::class)->name('report');
        Route::livewire('/{entry}/edit', StaffVanForm::class)->name('edit');
        Route::livewire('/{entry}', StaffVanShow::class)->name('show');
    });

    // Vendor Management (ported from CI3 Vendor, docs/superpowers/plans/2026-11-25-vendor-management.md)
    Route::prefix('vendors')->name('vendor.')->group(function () {
        Route::livewire('/', App\Livewire\Vendor\VendorList::class)->name('index');
        Route::livewire('/create', App\Livewire\Vendor\VendorForm::class)->name('create');
        Route::livewire('/discontinued', App\Livewire\Vendor\DiscontinuedList::class)->name('discontinued');
        Route::get('/export.csv', App\Http\Controllers\Vendor\ExportCsv::class)->name('export');
        Route::livewire('/{vendor}/edit', App\Livewire\Vendor\VendorForm::class)->whereNumber('vendor')->name('edit');
        Route::livewire('/{vendor}/vehicles', App\Livewire\Vendor\VendorVehiclesPage::class)->whereNumber('vendor')->name('vehicles');
        Route::get('/{vendor}/documents/{kind}', App\Http\Controllers\Vendor\ShowDocument::class)->whereNumber('vendor')
            ->whereIn('kind', App\Services\Vendor\Vendors::DOCUMENTS)->name('document');
        Route::livewire('/{vendor}', App\Livewire\Vendor\VendorShow::class)->whereNumber('vendor')->name('show');
    });

    // Installments Management: advance payments (ported from CI3 Installments, docs/superpowers/plans/2026-11-26-installments.md)
    Route::prefix('advances')->name('installments.')->group(function () {
        Route::livewire('/', App\Livewire\Installments\AdvanceList::class)->name('index');
        Route::livewire('/create', App\Livewire\Installments\AdvanceForm::class)->name('create');
        Route::livewire('/reasons', App\Livewire\Installments\ReasonList::class)->name('reasons');
        Route::get('/export.csv', App\Http\Controllers\Installments\ExportCsv::class)->name('export');
        Route::get('/report', App\Http\Controllers\Installments\PrintReport::class)->name('report');
        Route::livewire('/{advance}/edit', App\Livewire\Installments\AdvanceForm::class)->whereNumber('advance')->name('edit');
        Route::get('/{advance}/document', App\Http\Controllers\Installments\ShowDocument::class)->whereNumber('advance')->name('document');
        Route::livewire('/{advance}', App\Livewire\Installments\AdvanceShow::class)->whereNumber('advance')->name('show');
    });

    // Asset Management (ported from CI3 Inventory, docs/superpowers/plans/2026-11-26-assets.md)
    Route::prefix('assets')->name('assets.')->group(function () {
        foreach (['type' => ['types', 'types'], 'unit' => ['units', 'units'], 'asset' => ['items', 'items']] as $kind => [$path, $name]) {
            Route::livewire("/{$path}", App\Livewire\Assets\CatalogList::class)->defaults('kind', $kind)->name("{$name}.index");
            Route::livewire("/{$path}/create", App\Livewire\Assets\CatalogForm::class)->defaults('kind', $kind)->name("{$name}.create");
            Route::livewire("/{$path}/{id}/edit", App\Livewire\Assets\CatalogForm::class)->defaults('kind', $kind)->whereNumber('id')->name("{$name}.edit");
        }
        Route::get('/items/export.csv', [App\Http\Controllers\Assets\ExportCsv::class, 'assets'])->name('items.export');
        Route::livewire('/', App\Livewire\Assets\StockList::class)->name('index');
        Route::livewire('/create', App\Livewire\Assets\StockForm::class)->name('create');
        Route::livewire('/receive', App\Livewire\Assets\ReceivePage::class)->name('receive');
        Route::livewire('/import', App\Livewire\Assets\ImportPage::class)->name('import');
        Route::get('/import/template.csv', [App\Http\Controllers\Assets\ExportCsv::class, 'template'])->name('import.template');
        Route::livewire('/summary', App\Livewire\Assets\SummaryPage::class)->name('summary');
        Route::get('/summary/{academy}/print', App\Http\Controllers\Assets\PrintSummary::class)->whereNumber('academy')->name('summary.print');
        Route::get('/export.csv', [App\Http\Controllers\Assets\ExportCsv::class, 'stock'])->name('export');
        Route::get('/history.csv', [App\Http\Controllers\Assets\ExportCsv::class, 'history'])->name('history.export');
        Route::livewire('/{stock}/edit', App\Livewire\Assets\StockForm::class)->whereNumber('stock')->name('edit');
        Route::livewire('/{stock}', App\Livewire\Assets\StockShow::class)->whereNumber('stock')->name('show');
    });

    // Seat Control (ported from CI3 Vehicleseatcontrol, docs/superpowers/plans/2026-11-27-seat-control.md)
    Route::prefix('seats')->name('seats.')->group(function () {
        Route::livewire('/vehicle-maximums', App\Livewire\Seats\VehicleMaximumsPage::class)->name('maximums');
        foreach (['vehicle' => 'vehicles', 'conductor' => 'conductors', 'driver' => 'drivers'] as $kind => $path) {
            Route::livewire("/{$path}", App\Livewire\Seats\LimitList::class)->defaults('kind', $kind)->name("{$kind}.index");
            Route::livewire("/{$path}/create", App\Livewire\Seats\LimitForm::class)->defaults('kind', $kind)->name("{$kind}.create");
            Route::livewire("/{$path}/counts", App\Livewire\Seats\CountPage::class)->defaults('kind', $kind)->name("{$kind}.counts");
            Route::livewire("/{$path}/{id}/edit", App\Livewire\Seats\LimitForm::class)->defaults('kind', $kind)->whereNumber('id')->name("{$kind}.edit");
        }
    });

    // Conductor Management (ported from CI3 Conductor + its continue process, docs/superpowers/plans/2026-11-27-conductor.md)
    Route::prefix('conductors')->name('conductor.')->group(function () {
        Route::livewire('/', App\Livewire\Conductor\ConductorList::class)->defaults('status', 'active')->name('index');
        Route::livewire('/discontinued', App\Livewire\Conductor\ConductorList::class)->defaults('status', 'discontinued')->name('discontinued');
        Route::livewire('/create', App\Livewire\Conductor\ConductorForm::class)->name('create');
        Route::get('/export.csv', [App\Http\Controllers\Conductor\ConductorFiles::class, 'csv'])->name('export');
        Route::livewire('/assign', App\Livewire\Conductor\AssignContract::class)->name('assign');
        Route::livewire('/assign-trust', App\Livewire\Conductor\AssignTrust::class)->name('assign-trust');
        Route::livewire('/{id}/edit', App\Livewire\Conductor\ConductorForm::class)->whereNumber('id')->name('edit');
        Route::livewire('/{id}/continue', App\Livewire\Conductor\ContinueForm::class)->whereNumber('id')->name('continue');
        Route::get('/{conductor}/documents/{kind}', [App\Http\Controllers\Conductor\ConductorFiles::class, 'document'])->whereNumber('conductor')
            ->whereIn('kind', array_keys(App\Services\Continue\ContinueRequests::TYPES['conductor']['documents']))->name('document');
        Route::livewire('/{id}', App\Livewire\Conductor\ConductorShow::class)->whereNumber('id')->name('show');
    });

    // Route Management (ported from CI3 Route, docs/superpowers/plans/2026-11-28-route-management.md)
    Route::prefix('places')->name('places.')->group(function () {
        Route::livewire('/import', App\Livewire\Stoppages\PlaceImport::class)->name('import');
        Route::livewire('/{kind}', App\Livewire\Stoppages\PlaceList::class)->whereIn('kind', array_keys(App\Services\Stoppages\Places::KINDS))->name('index');
        Route::livewire('/{kind}/create', App\Livewire\Stoppages\PlaceForm::class)->whereIn('kind', array_keys(App\Services\Stoppages\Places::KINDS))->name('create');
        Route::livewire('/{kind}/{id}/edit', App\Livewire\Stoppages\PlaceForm::class)->whereIn('kind', array_keys(App\Services\Stoppages\Places::KINDS))->whereNumber('id')->name('edit');
    });
    Route::prefix('stoppages')->name('stoppages.')->group(function () {
        Route::livewire('/', App\Livewire\Stoppages\StoppageList::class)->name('index');
        Route::livewire('/create', App\Livewire\Stoppages\StoppageForm::class)->name('create');
        Route::get('/export.csv', [App\Http\Controllers\Stoppages\StoppageFiles::class, 'csv'])->name('export');
        Route::livewire('/assign', App\Livewire\Stoppages\AssignForm::class)->name('assign');
        Route::livewire('/assigned', App\Livewire\Stoppages\AssignedList::class)->name('assigned');
        Route::livewire('/vehicles/{vehicle}', App\Livewire\Stoppages\RoutePage::class)->whereNumber('vehicle')->name('route');
        Route::get('/vehicles/{vehicle}/print', [App\Http\Controllers\Stoppages\StoppageFiles::class, 'printRoute'])->whereNumber('vehicle')->name('route.print');
        Route::get('/vehicles/{vehicle}/export.csv', [App\Http\Controllers\Stoppages\StoppageFiles::class, 'routeCsv'])->whereNumber('vehicle')->name('route.export');
        Route::livewire('/{id}/edit', App\Livewire\Stoppages\StoppageForm::class)->whereNumber('id')->name('edit');
    });

    // Driver Management (ported from CI3 Driver + its continue process, docs/superpowers/plans/2026-11-28-driver.md)
    Route::prefix('drivers')->name('driver.')->group(function () {
        Route::livewire('/', App\Livewire\Driver\DriverList::class)->defaults('status', 'active')->name('index');
        Route::livewire('/discontinued', App\Livewire\Driver\DriverList::class)->defaults('status', 'discontinued')->name('discontinued');
        Route::livewire('/create', App\Livewire\Driver\DriverForm::class)->name('create');
        Route::get('/export.csv', [App\Http\Controllers\Driver\DriverFiles::class, 'csv'])->name('export');
        Route::livewire('/assign', App\Livewire\Driver\AssignContract::class)->name('assign');
        Route::livewire('/assign-trust', App\Livewire\Driver\AssignTrust::class)->name('assign-trust');
        Route::livewire('/assigned-flags', App\Livewire\Driver\FixFlags::class)->name('fix-flags');
        Route::livewire('/fuel-transactions', App\Livewire\Driver\SettleTransactions::class)->name('settle');
        Route::livewire('/{id}/edit', App\Livewire\Driver\DriverForm::class)->whereNumber('id')->name('edit');
        Route::livewire('/{id}/continue', App\Livewire\Driver\ContinueForm::class)->whereNumber('id')->name('continue');
        Route::get('/{driver}/photo', [App\Http\Controllers\Driver\DriverFiles::class, 'photo'])->whereNumber('driver')->name('photo');
        Route::get('/{driver}/documents/{kind}', [App\Http\Controllers\Driver\DriverFiles::class, 'document'])->whereNumber('driver')
            ->whereIn('kind', array_keys(App\Services\Continue\ContinueRequests::TYPES['driver']['documents']))->name('document');
        Route::livewire('/{id}', App\Livewire\Driver\DriverShow::class)->whereNumber('id')->name('show');
    });

    // Battery Management (ported from CI3 Battery, docs/superpowers/plans/2026-11-27-battery.md)
    Route::prefix('batteries')->name('battery.')->group(function () {
        foreach (['make' => 'makes', 'model' => 'models'] as $kind => $path) {
            Route::livewire("/{$path}", App\Livewire\Battery\CatalogList::class)->defaults('kind', $kind)->name("{$path}.index");
            Route::livewire("/{$path}/create", App\Livewire\Battery\CatalogForm::class)->defaults('kind', $kind)->name("{$path}.create");
            Route::livewire("/{$path}/{id}/edit", App\Livewire\Battery\CatalogForm::class)->defaults('kind', $kind)->whereNumber('id')->name("{$path}.edit");
        }
        Route::livewire('/', App\Livewire\Battery\BatteryList::class)->name('index');
        Route::livewire('/create', App\Livewire\Battery\BatteryForm::class)->name('create');
        Route::get('/export.csv', [App\Http\Controllers\Battery\BatteryExports::class, 'csv'])->name('export');
        Route::get('/print', [App\Http\Controllers\Battery\BatteryExports::class, 'printList'])->name('print');
        Route::livewire('/changes', App\Livewire\Battery\ChangeList::class)->name('changes');
        Route::get('/changes/{log}/voucher', [App\Http\Controllers\Battery\BatteryExports::class, 'voucher'])->whereNumber('log')->name('voucher');
        Route::get('/changes/{log}/document', [App\Http\Controllers\Battery\ShowFile::class, 'logDocument'])->whereNumber('log')->name('log-document');
        Route::livewire('/verification', App\Livewire\Battery\VerificationList::class)->name('verification');
        Route::get('/verification/{verification}/photo', [App\Http\Controllers\Battery\ShowFile::class, 'photo'])->whereNumber('verification')->name('verification.photo');
        Route::livewire('/old', App\Livewire\Battery\OldBatteries::class)->name('old');
        Route::get('/old/export.csv', [App\Http\Controllers\Battery\BatteryExports::class, 'oldCsv'])->name('old.export');
        Route::livewire('/{battery}/edit', App\Livewire\Battery\BatteryForm::class)->whereNumber('battery')->name('edit');
        Route::livewire('/{battery}/change', App\Livewire\Battery\ChangeBattery::class)->whereNumber('battery')->name('change');
        Route::get('/{battery}/document', [App\Http\Controllers\Battery\ShowFile::class, 'document'])->whereNumber('battery')->name('document');
        Route::livewire('/{battery}', App\Livewire\Battery\BatteryShow::class)->whereNumber('battery')->name('show');
    });

    // Generator Management (ported from CI3 GeneratorController, docs/superpowers/plans/2026-11-26-generators.md)
    Route::prefix('generators')->name('generators.')->group(function () {
        Route::prefix('bills')->name('bills.')->group(function () {
            Route::livewire('/', App\Livewire\Generators\BillList::class)->name('index');
            Route::livewire('/create', App\Livewire\Generators\BillForm::class)->name('create');
            Route::get('/export.csv', [App\Http\Controllers\Generators\BillExports::class, 'csv'])->name('export');
            Route::get('/report', [App\Http\Controllers\Generators\BillExports::class, 'report'])->name('report');
            Route::livewire('/{bill}/edit', App\Livewire\Generators\BillForm::class)->whereNumber('bill')->name('edit');
            Route::get('/{bill}/documents/{kind}', [App\Http\Controllers\Generators\ShowDocument::class, 'bill'])->whereNumber('bill')
                ->whereIn('kind', App\Services\Generators\GeneratorBills::FILES)->name('document');
            Route::livewire('/{bill}', App\Livewire\Generators\BillShow::class)->whereNumber('bill')->name('show');
        });
        Route::livewire('/', App\Livewire\Generators\GeneratorList::class)->name('index');
        Route::livewire('/create', App\Livewire\Generators\GeneratorForm::class)->name('create');
        Route::livewire('/{generator}/edit', App\Livewire\Generators\GeneratorForm::class)->whereNumber('generator')->name('edit');
        Route::get('/{generator}/documents/{kind}', [App\Http\Controllers\Generators\ShowDocument::class, 'generator'])->whereNumber('generator')
            ->whereIn('kind', App\Services\Generators\Generators::FILES)->name('document');
        Route::livewire('/{generator}', App\Livewire\Generators\GeneratorShow::class)->whereNumber('generator')->name('show');
    });

    // Agency Management (ported from CI3 Agency, docs/superpowers/plans/2026-11-25-agency-management.md)
    Route::prefix('agencies')->name('agency.')->group(function () {
        Route::livewire('/', App\Livewire\Agency\AgencyList::class)->name('index');
        Route::livewire('/create', App\Livewire\Agency\AgencyForm::class)->name('create');
        Route::get('/export.csv', App\Http\Controllers\Agency\ExportCsv::class)->name('export');
        Route::livewire('/{agency}/edit', App\Livewire\Agency\AgencyForm::class)->whereNumber('agency')->name('edit');
        Route::livewire('/{agency}', App\Livewire\Agency\AgencyShow::class)->whereNumber('agency')->name('show');
    });

    // Tasks Management (ported from CI3 Task, docs/superpowers/plans/2026-11-23-tasks.md)
    Route::prefix('tasks')->name('task.')->group(function () {
        Route::livewire('/', App\Livewire\Task\TaskList::class)->name('index');
        Route::livewire('/create', App\Livewire\Task\TaskForm::class)->name('create');
        Route::get('/export.csv', App\Http\Controllers\Task\ExportCsv::class)->name('export');
        Route::livewire('/points', App\Livewire\Task\TaskPoints::class)->name('points');
        Route::get('/points.csv', App\Http\Controllers\Task\PointsCsv::class)->name('points.csv');
        Route::get('/points/{staff}/report', App\Http\Controllers\Task\PointsReport::class)->whereNumber('staff')->name('points.report');
        Route::livewire('/types', App\Livewire\Task\TaskTypeList::class)->name('types');
        Route::livewire('/{task}/edit', App\Livewire\Task\TaskForm::class)->whereNumber('task')->name('edit');
        Route::get('/{task}/file', App\Http\Controllers\Task\ShowFile::class)->whereNumber('task')->name('file');
        Route::get('/{task}/proof/{assignment}', App\Http\Controllers\Task\ShowFile::class)->whereNumber(['task', 'assignment'])->name('proof');
        Route::livewire('/{task}', App\Livewire\Task\TaskShow::class)->whereNumber('task')->name('show');
    });

    // Fuel Management (ported from CI3 Petrolstation, docs/superpowers/plans/2026-11-20-fuel-management.md)
    Route::prefix('fuel')->name('fuel.')->group(function () {
        Route::livewire('/', EntryList::class)->name('entries.index');
        Route::livewire('/create', EntryForm::class)->name('entries.create');
        Route::livewire('/mileage', Mileage::class)->name('mileage');
        Route::livewire('/consumption', Consumption::class)->name('consumption');
        Route::get('/consumption.csv', ConsumptionCsv::class)->name('consumption.csv');
        Route::livewire('/stations', StationList::class)->name('stations.index');
        Route::livewire('/stations/create', StationForm::class)->name('stations.create');
        Route::livewire('/stations/{station}/edit', StationForm::class)->name('stations.edit');
        Route::livewire('/{entry}/edit', EntryForm::class)->name('entries.edit');
        Route::get('/{entry}/voucher', Voucher::class)->name('entries.voucher');
    });

    // Telecalling (ported from CI3 Telecalling, docs/superpowers/plans/2026-11-19-telecalling.md)
    Route::prefix('telecalling')->name('telecalling.')->group(function () {
        Route::livewire('/', CallList::class)->name('index');
        Route::livewire('/create', CallForm::class)->name('create');
        Route::livewire('/{call}/edit', CallForm::class)->name('edit');
        Route::livewire('/{call}', CallShow::class)->name('show');
    });

    // Special Tour/Trip (ported from CI3 Specialtour, docs/superpowers/plans/2026-11-19-special-tour.md)
    Route::prefix('special-tours')->name('tour.')->group(function () {
        Route::livewire('/', TourList::class)->name('index');
        Route::livewire('/create', TourForm::class)->name('create');
        Route::get('/export.csv', App\Http\Controllers\Tour\ExportCsv::class)->name('export.csv');
        Route::get('/report', PrintReport::class)->name('export.report');
        Route::livewire('/{tour}/edit', TourForm::class)->name('edit');
        Route::livewire('/{tour}', TourShow::class)->name('show');
        Route::get('/{tour}/document', App\Http\Controllers\Tour\ShowDocument::class)->name('document');
    });

    // Map Management, part 2: route maps (ported from CI3 Map/Student, docs/superpowers/plans/2026-11-18-map-management-routes.md)
    Route::prefix('maps')->name('maps.')->group(function () {
        Route::livewire('/routes', RouteMap::class)->name('routes');
        Route::livewire('/vehicles', VehicleMap::class)->name('vehicles');
        Route::get('/vehicles.csv', VehicleRoutesCsv::class)->name('vehicles.csv');
        Route::livewire('/heatmap', Heatmap::class)->name('heatmap');
    });

    // Map Management, part 1: GPS (ported from CI3 Livemap/Gpsaccess, docs/superpowers/plans/2026-11-18-map-management-gps.md)
    Route::prefix('gps')->name('gps.')->group(function () {
        Route::livewire('/access', AccessList::class)->name('access.index');
        Route::livewire('/access/create', AccessForm::class)->name('access.create');
        Route::livewire('/access/{staff}/edit', AccessForm::class)->name('access.edit');
        Route::livewire('/', Track::class)->name('track');
        Route::livewire('/devices/{device}', Live::class)->name('live');
        Route::livewire('/devices/{device}/history', History::class)->name('history');
        Route::get('/devices/{device}/history.kml', HistoryKml::class)->name('history.kml');
        Route::livewire('/report', Report::class)->name('report');
        Route::get('/report.csv', ReportCsv::class)->name('report.csv');
    });

    // Software Management (ported from CI3 Software, docs/superpowers/plans/2026-11-18-software-management.md)
    Route::prefix('software')->name('software.')->group(function () {
        Route::livewire('/roles', RoleList::class)->name('roles.index');
        Route::livewire('/roles/create', RoleForm::class)->name('roles.create');
        Route::livewire('/roles/{id}/edit', RoleForm::class)->name('roles.edit');
        Route::livewire('/banks', BankList::class)->name('banks.index');
        Route::livewire('/banks/create', BankForm::class)->name('banks.create');
        Route::livewire('/banks/{id}/edit', BankForm::class)->name('banks.edit');
        Route::livewire('/brokers', BrokerList::class)->name('brokers.index');
        Route::livewire('/brokers/create', BrokerForm::class)->name('brokers.create');
        Route::livewire('/brokers/{id}/edit', BrokerForm::class)->name('brokers.edit');
        Route::livewire('/shift-timings', ShiftTimings::class)->name('shifts');
        Route::livewire('/academy-devices', AcademyDevices::class)->name('devices');
    });

    // Material Management (ported from CI3 Material, docs/superpowers/plans/2026-11-11-material-management.md)
    foreach (['type' => ['material/types', 'material.types'], 'unit' => ['material/units', 'material.units'], 'material' => ['material', 'material']] as $kind => [$path, $name]) {
        Route::livewire("/{$path}", CatalogList::class)->defaults('kind', $kind)->name("{$name}.index");
        Route::livewire("/{$path}/create", CatalogForm::class)->defaults('kind', $kind)->name("{$name}.create");
        Route::livewire("/{$path}/{id}/edit", CatalogForm::class)->defaults('kind', $kind)->name("{$name}.edit");
    }

    // Formats and Documents (ported from CI3 Formats, docs/superpowers/plans/2026-11-11-formats-and-documents.md)
    Route::prefix('formats')->name('formats.')->group(function () {
        Route::livewire('/', FormatList::class)->name('index');
        Route::livewire('/create', FormatForm::class)->name('create');
        Route::livewire('/{format}/edit', FormatForm::class)->name('edit');
        Route::livewire('/{format}', FormatShow::class)->name('show');
        Route::get('/{format}/document', App\Http\Controllers\Formats\ShowDocument::class)->name('document');
    });

    // Interview Management (ported from CI3 Interview, docs/superpowers/plans/2026-11-11-interview-management-pilot.md)
    Route::prefix('interview')->name('interview.')->group(function () {
        Route::livewire('/', CandidateList::class)->name('index');
        Route::get('/export', ExportCandidates::class)->name('export');
        Route::livewire('/create', CandidateForm::class)->name('create');
        Route::livewire('/{candidate}/edit', CandidateForm::class)->name('edit');
        Route::livewire('/{candidate}', CandidateShow::class)->name('show');
    });

    // Living style guide (docs/ui/design-system.md): sample data only, never registered outside local.
    if (app()->environment('local')) {
        Route::livewire('/ui-kit', UiKit::class)->name('ui-kit');
    }
});
