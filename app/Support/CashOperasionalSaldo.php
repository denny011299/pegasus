<?php

namespace App\Support;

class CashOperasionalSaldo
{
    // Delta kas dipakai saat ACC dan migrasi. Delta dompet hanya untuk histori lama.
    public const LEDGERS = [
        'besar' => [
            'table' => 'cashes', 'pk' => 'cash_id', 'date' => 'cash_date', 'owner' => null, 'anchor' => null,
            'delta' => CashBesarSaldo::DELTA_SQL,
        ],
        'admin' => [
            'table' => 'cash_admins', 'pk' => 'ca_id', 'date' => 'ca_date', 'owner' => null, 'anchor' => null,
            'delta' => 'CASE
                WHEN ca_type = 1 AND ca_aksi = 1 THEN ca_nominal
                WHEN ca_type = 1 AND ca_aksi = 2 THEN -ca_nominal
                WHEN ca_type = 2 THEN -ca_nominal
                ELSE 0 END',
        ],
        'gudang' => [
            'table' => 'cash_gudangs', 'pk' => 'cg_id', 'date' => 'cg_date', 'owner' => null, 'anchor' => null,
            'delta' => 'CASE
                WHEN cg_type = 1 AND cg_aksi = 1 THEN cg_nominal
                WHEN cg_type = 1 AND cg_aksi = 2 THEN -cg_nominal
                WHEN cg_type = 2 THEN -cg_nominal
                ELSE 0 END',
        ],
        'armada' => [
            'table' => 'cash_armadas', 'pk' => 'cr_id', 'date' => 'cr_date', 'owner' => 'customer_id', 'anchor' => 'customer_saldo',
            'delta' => 'CASE
                WHEN COALESCE(ref_direction, 0) = 3 THEN 0
                WHEN cr_type = 1 THEN cr_nominal
                WHEN cr_type >= 2 THEN -cr_nominal
                ELSE 0 END',
        ],
        'sales' => [
            'table' => 'cash_sales', 'pk' => 'cs_id', 'date' => 'cs_date', 'owner' => 'staff_id', 'anchor' => 'staff_saldo',
            'delta' => 'CASE
                WHEN COALESCE(ref_direction, 0) = 3 THEN 0
                WHEN (cs_type = 1 AND cs_aksi = 1) OR (cs_type = 2 AND cs_transaction = 1) THEN cs_nominal
                ELSE -cs_nominal END',
        ],
    ];
}
