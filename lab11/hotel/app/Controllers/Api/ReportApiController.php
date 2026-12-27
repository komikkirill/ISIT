<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\ReportRepository;

final class ReportApiController
{
    public function summary(): void
    {
        require_role('admin');
        json_response((new ReportRepository())->summary());
    }
}
