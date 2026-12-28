<?php

namespace App\Support;

class CashBesarSaldo
{
    // Setoran Sales dilaporkan terpisah dari saldo kas.
    public const DELTA_SQL = 'CASE
        WHEN cash_type = 1 THEN cash_nominal
        WHEN cash_type = 2 THEN -cash_nominal
        WHEN cash_type = 3 AND cash_tujuan != 4 THEN -cash_nominal
        ELSE 0 END';
}
