<?php

namespace App\Migration\Parity;

/** One report/listing compared between CI3's SQL and the Laravel query on the real database (spec §11.2). */
interface Comparison
{
    public function name(): string;

    /** @return list<array{case: string, legacy: int, laravel: int, match: bool}> */
    public function run(): array;

    /** @return list<string> deliberate differences from CI3 that the comparison allows for (shown with the results) */
    public function notes(): array;
}
