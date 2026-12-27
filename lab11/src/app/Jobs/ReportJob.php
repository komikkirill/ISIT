<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use App\Models\ReportRequestRepository;
use RuntimeException;

final class ReportJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) ($payload['report_id'] ?? 0);
        $requests = new ReportRequestRepository();
        $report = $requests->find($id);
        if (!$report) {
            throw new RuntimeException('Заявка не найдена');
        }
        $dir = BASE_PATH . '/storage/reports/';
        $name = "report-$id.csv";
        if ($report['status'] === 'done' && is_file($dir . $name)) {
            return;
        }
        $temp = $dir . $name . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            $requests->markProcessing($id);
            Jobs::pause(config('queue')['report_seconds']);
            $rows = Database::connection()->query(
                'SELECT t.id, p.title AS project, t.title, t.status, t.priority, t.due_date
                 FROM tasks t JOIN projects p ON p.id = t.project_id ORDER BY t.id'
            );
            $file = fopen($temp, 'xb');
            if (!$file || fwrite($file, "\xEF\xBB\xBF") !== 3) {
                throw new RuntimeException('Ошибка создания CSV');
            }
            $this->line($file, ['id', 'project', 'title', 'status', 'priority', 'due_date']);
            $count = 0;
            while ($row = $rows->fetch(\PDO::FETCH_NUM)) {
                $this->line($file, $row);
                $count++;
            }
            if (!fflush($file) || !fclose($file) || !rename($temp, $dir . $name)) {
                throw new RuntimeException('Ошибка сохранения CSV');
            }
            $requests->markDone($id, $name, $count);
        } catch (\Throwable $e) {
            $requests->markFailed($id, 'Не удалось сформировать CSV');
            throw $e;
        } finally {
            if (isset($file) && is_resource($file)) {
                fclose($file);
            }
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }

    private function line($file, array $fields): void
    {
        // Защита от интерпретации пользовательского текста как формулы Excel.
        foreach ($fields as &$value) {
            if (is_string($value) && preg_match('/^\s*[=+@-]/', $value)) {
                $value = "'" . $value;
            }
        }
        if (fputcsv($file, $fields, ';', '"', '', "\r\n") === false) {
            throw new RuntimeException('Ошибка записи строки CSV');
        }
    }
}
