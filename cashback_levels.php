<?php
// Public informational tiers only. 1C remains authoritative for actual accrual.
// Thresholds are strictly exceeded, not greater-than-or-equal.
function pv_cashback_levels(): array {
    return [
        ['percent'=>1,'above'=>null],
        ['percent'=>2,'above'=>10000],
        ['percent'=>3,'above'=>30000],
        ['percent'=>4,'above'=>70000],
        ['percent'=>5,'above'=>120000],
    ];
}
