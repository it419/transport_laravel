<?php

namespace App\Shell;

/**
 * CI3 pages that now live in Laravel: CI3 menu path (controller_name/slug) => Laravel route name.
 * The sidebar and the command palette open these directly instead of going through the SSO bridge.
 * Add each ported module's menu pages here (and its routes to Navigation::ROUTE_AREAS).
 */
final class PortedPages
{
    private const PAGES = [
        'interview/interview' => 'interview.index',
        'interview/add_interview' => 'interview.create',
        'formats/formats' => 'formats.index',
        'formats/add_formats' => 'formats.create',
        'material/material_type' => 'material.types.index',
        'material/add_material_type' => 'material.types.create',
        'material/material_unit' => 'material.units.index',
        'material/add_material_unit' => 'material.units.create',
        'material/material' => 'material.index',
        'material/add_material' => 'material.create',
        'strikesettlement/strike_settlement' => 'strike.index',
        'strikesettlement/add_strike_settlement' => 'strike.create',
        'serviceschedule/index' => 'service.schedule',
        'serviceschedule/due_list/service' => ['service.due', ['type' => 'service']],
        'serviceschedule/due_list/greasing' => ['service.due', ['type' => 'greasing']],
        'serviceschedule/due_list/washing' => ['service.due', ['type' => 'washing']],
        'log/vehicle_log' => ['logs.index', ['kind' => 'vehicles']],
        'log/staff_log' => ['logs.index', ['kind' => 'staff']],
        'log/stoppage_log' => ['logs.index', ['kind' => 'stoppages']],
        'log/vehicle_discontinue_log' => ['logs.index', ['kind' => 'discontinued']],
        'document/add_document' => 'documents.index',
        'document/document_log' => 'documents.issued',
        'parkinglocation/parking_location' => 'parking.locations.index',
        'parkinglocation/add' => 'parking.locations.create',
        'vehicleparking/vehicle_parking' => 'parking.assignments.index',
        'vehicleparking/add' => 'parking.assignments.create',
        'vehicleparking/status_list' => 'parking.status',
        'parkinglocation/last_parking_list' => 'parking.reports.index',
        'parkinglocation/archived_last_parking_list' => ['parking.reports.index', ['archived' => 1]],
        'software/roles' => 'software.roles.index',
        'software/add_role' => 'software.roles.create',
        'software/banks' => 'software.banks.index',
        'software/add_bank' => 'software.banks.create',
        'software/brokers' => 'software.brokers.index',
        'software/add_broker' => 'software.brokers.create',
        'software/add_shift_timing' => 'software.shifts',
        'software/academy_devices' => 'software.devices',
        'livemap/track' => 'gps.track',
        'livemap/gps_report' => 'gps.report',
        'gpsaccess/gps_access' => 'gps.access.index',
        'map/map' => 'maps.routes',
        'map/academy_heatmap' => 'maps.heatmap',
        'student/view_vehicle_wise_route' => 'maps.vehicles',
        'specialtour/tour' => 'tour.index',
        'specialtour/add_tour' => 'tour.create',
        'telecalling/telecalling' => 'telecalling.index',
        'telecalling/add_telecalling' => 'telecalling.create',
        'petrolstation/petrolstation' => 'fuel.stations.index',
        'petrolstation/add_petrol_station' => 'fuel.stations.create',
        'petrolstation/issue_fuel' => 'fuel.entries.index',
        'petrolstation/add_issue_fuel' => 'fuel.entries.create',
        'vehicleroute/vehicle_route_listing' => 'routeassign.index',
        'vehicleroute/vehicle_route_assign' => 'routeassign.create',
        'issuenotice/issuenotice' => 'notice.index',
        'issuenotice/issue_notice' => 'notice.create',
        'notification/add_notification' => 'notification.create',
        'notification/notification' => 'notification.index',
        'notification/add_whatsappmessage' => 'notification.whatsapp',
        'notification/add_whatsappattachment' => 'notification.attachment',
        'notification/add_bulkmessage' => 'notification.bulk.create',
        'notification/bulkmessage_log' => 'notification.bulk.log',
        'staffvan/add_staffvan' => 'staffvan.create',
        'staffvan/staffvan' => 'staffvan.index',
        'vendor/vendor' => 'vendor.index',
        'vendor/add_vendor' => 'vendor.create',
        'vendor/assign_vendor' => 'vendor.index',
        'vendor/discontinued_vendor' => 'vendor.discontinued',
        'installments/index' => 'installments.index',
        'installments/add' => 'installments.create',
        'agency/agency' => 'agency.index',
        'agency/add_agency' => 'agency.create',
        'task/index' => 'task.index',
        'task/create' => 'task.create',
        'task/points' => 'task.points',
        'task/types' => 'task.types',
    ];

    /** A route name, or [route name, parameters] for pages one route serves with a parameter. */
    public static function url(string $legacyPath): ?string
    {
        $page = self::PAGES[$legacyPath] ?? null;

        return match (true) {
            $page === null => null,
            is_array($page) => route($page[0], $page[1]),
            default => route($page),
        };
    }
}
