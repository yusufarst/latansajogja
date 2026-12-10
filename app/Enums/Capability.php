<?php

namespace App\Enums;

/** Mirrors `capabilities` in contracts/permissions.json; T-SEC-01 keeps them equal. Each case is a Gate ability. */
enum Capability: string
{
    case ProjectsManage = 'projects.manage';
    case DocumentsFinalize = 'documents.finalize';
    case DocumentsCorrect = 'documents.correct';
    case BillingManage = 'billing.manage';
    case PurchasesManage = 'purchases.manage';
    case InventoryManage = 'inventory.manage';
    case InventoryAdjust = 'inventory.adjust';
    case MasterdataManage = 'masterdata.manage';
    case DataImport = 'data.import';
    case ReportsView = 'reports.view';
    case ReportsProfit = 'reports.profit';
    case ReceivablesWriteoff = 'receivables.writeoff';
    case ProjectsOverride = 'projects.override';
    case CompaniesManage = 'companies.manage';
    case UsersManage = 'users.manage';
    case AuditView = 'audit.view';
    case BackupsManage = 'backups.manage';

    /** The admin role's base capabilities (permissions.json roles.admin.capabilities). */
    public const ADMIN_BASE = [
        self::ProjectsManage,
        self::DocumentsFinalize,
        self::DocumentsCorrect,
        self::BillingManage,
        self::InventoryManage,
        self::MasterdataManage,
    ];

    /** Admin toggles: users column => capability (permissions.json toggles). */
    public const TOGGLES = [
        'can_purchases' => self::PurchasesManage,
        'can_profit' => self::ReportsProfit,
        'can_import' => self::DataImport,
        'can_reports' => self::ReportsView,
        'can_stock_adjust' => self::InventoryAdjust,
    ];

    public function label(): string
    {
        return __('actions.capabilities.'.$this->value);
    }
}
