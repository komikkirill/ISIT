<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\PgRepository;

abstract class ResourceController
{
    protected PgRepository $repo;
    protected string $path;

    // В журнал попадают имена полей и код объекта без контактных данных гостя.
    protected function audit(string $action, int $id, array $details = []): void
    {
        $entity = rtrim($this->path, 's');
        \App\Core\Events::log($entity . '_' . $action, "$entity №$id — $action", [
            'entity_type' => $entity, 'entity_id' => $id, 'details' => $details,
        ]);
    }

    abstract protected function validate(array $data): array;

    protected function record(string $id): array
    {
        if (!ctype_digit($id) || (int)$id > 2147483647) {
            json_error('Запись не найдена', 404);
        }
        return $this->repo->find((int)$id) ?? json_error('Запись не найдена', 404);
    }

    public function index(): void
    {
        json_response($this->repo->all());
    }

    public function show(string $id): void
    {
        json_response($this->record($id));
    }

    public function store(): void
    {
        require_role('admin');
        $row = $this->repo->add($this->validate(json_input()));
        $this->audit('created', $row['id']);
        header("Location: /api/{$this->path}/{$row['id']}");
        json_response($row, 201);
    }

    public function update(string $id): void
    {
        require_role('admin');
        $old = $this->record($id);
        $data = json_input();
        if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
            $data += $old;
        }
        $row = $this->repo->update((int)$id, $this->validate($data)) ?? json_error('Запись не найдена', 404);
        $this->audit('updated', (int)$id, ['changed' => array_keys(array_diff_assoc($row, $old))]);
        json_response($row);
    }

    public function destroy(string $id): void
    {
        require_role('admin');
        $this->record($id);
        if (!$this->repo->delete((int)$id)) {
            json_error('Запись не найдена', 404);
        }
        $this->audit('deleted', (int)$id);
        no_content();
    }

    protected function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
