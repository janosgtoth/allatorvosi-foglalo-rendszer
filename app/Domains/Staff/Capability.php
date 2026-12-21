<?php

namespace App\Domains\Staff;

/**
 * Képesség szerinti jogok (Spatie-jogosultságnevek). A szerepkörökhöz a RolesAndPermissionsSeeder rendeli őket.
 */
enum Capability: string
{
    case AppointmentsViewOwn = 'appointments.view-own';
    case AppointmentsManageOwn = 'appointments.manage-own';
    case AppointmentsManageAny = 'appointments.manage-any';
    case WaitingRoomManage = 'waiting-room.manage';
    case OverviewView = 'overview.view';
    case AccountsManage = 'accounts.manage';
    case CatalogManage = 'catalog.manage';
    case ScheduleManage = 'schedule.manage';
    case DevicesManage = 'devices.manage';
    case MailFailuresManage = 'mail-failures.manage';
    case AuditView = 'audit.view';
}
