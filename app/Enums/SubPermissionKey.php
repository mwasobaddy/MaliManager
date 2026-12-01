<?php

namespace App\Enums;

/**
 * Fixed platform-wide catalog of sub-permissions that organization
 * sub-roles can grant. Keys are stored as "module.action".
 */
enum SubPermissionKey: string
{
    case PropertyManage = 'property.manage';
    case PropertyCreate = 'property.create';
    case PropertyEdit = 'property.edit';
    case PropertyDelete = 'property.delete';
    case PropertyDelegate = 'property.delegate';

    case UnitManage = 'unit.manage';
    case UnitCreate = 'unit.create';
    case UnitEdit = 'unit.edit';
    case UnitDelete = 'unit.delete';
    case UnitDelegate = 'unit.delegate';

    case LandParcelManage = 'land_parcel.manage';
    case LandParcelCreate = 'land_parcel.create';
    case LandParcelEdit = 'land_parcel.edit';
    case LandParcelDelete = 'land_parcel.delete';
    case LandParcelDelegate = 'land_parcel.delegate';

    case OccupantManage = 'occupant.manage';
    case OccupantCreate = 'occupant.create';
    case OccupantEdit = 'occupant.edit';
    case OccupantDelete = 'occupant.delete';

    case LeaseManage = 'lease.manage';
    case LeaseCreate = 'lease.create';
    case LeaseEdit = 'lease.edit';
    case LeaseDelete = 'lease.delete';
    case LeaseManageTemplates = 'lease.manage_templates';

    case PaymentManage = 'payment.manage';

    case PaymentRecord = 'payment.record';

    case DepositManage = 'deposit.manage';

    case DepositApprove = 'deposit.approve';

    case DepositReview = 'deposit.review';

    case ExpenseManage = 'expense.manage';

    case ExpenseRecord = 'expense.record';

    case ExpenseApprove = 'expense.approve';

    case MaintenanceManage = 'maintenance.manage';
    case MaintenanceCreate = 'maintenance.create';
    case MaintenanceEdit = 'maintenance.edit';
    case MaintenanceDelete = 'maintenance.delete';
    case MaintenanceDelegate = 'maintenance.delegate';

    case StaffManage = 'staff.manage';
    case StaffCreate = 'staff.create';
    case StaffEdit = 'staff.edit';
    case StaffDelete = 'staff.delete';

    case RoleManage = 'role.manage';

    case InspectionManage = 'inspection.manage';

    case UtilityManage = 'utility.manage';

    case AiUse = 'ai.use';

    case AuditView = 'audit.view';

    case BillingView = 'billing.view';

    /**
     * The module label for grouping in the UI.
     */
    public function module(): string
    {
        return match ($this) {
            self::PropertyManage, self::PropertyCreate, self::PropertyEdit, self::PropertyDelete, self::PropertyDelegate => 'property',
            self::UnitManage, self::UnitCreate, self::UnitEdit, self::UnitDelete, self::UnitDelegate => 'unit',
            self::LandParcelManage, self::LandParcelCreate, self::LandParcelEdit, self::LandParcelDelete, self::LandParcelDelegate => 'land_parcel',
            self::OccupantManage, self::OccupantCreate, self::OccupantEdit, self::OccupantDelete => 'occupant',
            self::LeaseManage, self::LeaseCreate, self::LeaseEdit, self::LeaseDelete, self::LeaseManageTemplates => 'lease',
            self::PaymentManage, self::PaymentRecord => 'payment',
            self::DepositManage, self::DepositApprove, self::DepositReview => 'deposit',
            self::ExpenseManage, self::ExpenseRecord, self::ExpenseApprove => 'expense',
            self::MaintenanceManage, self::MaintenanceCreate, self::MaintenanceEdit, self::MaintenanceDelete, self::MaintenanceDelegate => 'maintenance',
            self::StaffManage, self::StaffCreate, self::StaffEdit, self::StaffDelete => 'staff',
            self::RoleManage => 'role',
            self::InspectionManage => 'inspection',
            self::UtilityManage => 'utility',
            self::AiUse => 'ai',
            self::AuditView => 'audit',
            self::BillingView => 'billing',
        };
    }

    /**
     * Human-readable module label for grouped permission pickers.
     */
    public function moduleLabel(): string
    {
        return match ($this->module()) {
            'property' => 'Properties',
            'unit' => 'Units',
            'land_parcel' => 'Land parcels',
            'occupant' => 'Occupants',
            'lease' => 'Leases',
            'payment' => 'Payments',
            'deposit' => 'Deposits',
            'expense' => 'Expenses',
            'maintenance' => 'Maintenance',
            'staff' => 'Staff',
            'role' => 'Roles',
            'inspection' => 'Inspections',
            'utility' => 'Utilities',
            'ai' => 'AI assistant',
            'audit' => 'Audit log',
            'billing' => 'Billing',
            default => ucfirst($this->module()),
        };
    }

    /**
     * Human-readable label for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::PropertyManage => 'Manage properties',
            self::PropertyCreate => 'Create properties',
            self::PropertyEdit => 'Edit properties',
            self::PropertyDelete => 'Delete properties',
            self::PropertyDelegate => 'Delegate properties',
            self::UnitManage => 'Manage units',
            self::UnitCreate => 'Create units',
            self::UnitEdit => 'Edit units',
            self::UnitDelete => 'Delete units',
            self::UnitDelegate => 'Delegate units',
            self::LandParcelManage => 'Manage land parcels',
            self::LandParcelCreate => 'Create land parcels',
            self::LandParcelEdit => 'Edit land parcels',
            self::LandParcelDelete => 'Delete land parcels',
            self::LandParcelDelegate => 'Delegate land parcels',
            self::OccupantManage => 'Manage occupants',
            self::OccupantCreate => 'Create occupants',
            self::OccupantEdit => 'Edit occupants',
            self::OccupantDelete => 'Delete occupants',
            self::LeaseManage => 'Manage leases',
            self::LeaseCreate => 'Create leases',
            self::LeaseEdit => 'Edit leases',
            self::LeaseDelete => 'Delete leases',
            self::LeaseManageTemplates => 'Manage agreement templates',
            self::PaymentManage => 'Manage payments',
            self::PaymentRecord => 'Record payments',
            self::DepositManage => 'Manage deposits and refunds',
            self::DepositApprove => 'Approve deposit refunds',
            self::DepositReview => 'Review deposit deductions',
            self::ExpenseManage => 'Manage expenses',
            self::ExpenseRecord => 'Record expenses',
            self::ExpenseApprove => 'Approve expenses',
            self::MaintenanceManage => 'Manage maintenance requests',
            self::MaintenanceCreate => 'Create maintenance requests',
            self::MaintenanceEdit => 'Edit maintenance requests',
            self::MaintenanceDelete => 'Delete maintenance requests',
            self::MaintenanceDelegate => 'Delegate maintenance requests',
            self::InspectionManage => 'Manage inspections',
            self::UtilityManage => 'Manage utility charges',
            self::AiUse => 'Use the AI assistant',
            self::StaffManage => 'Manage staff',
            self::StaffCreate => 'Create staff',
            self::StaffEdit => 'Edit staff',
            self::StaffDelete => 'Delete staff',
            self::RoleManage => 'Manage roles',
            self::AuditView => 'View audit log',
            self::BillingView => 'View billing',
        };
    }
}
