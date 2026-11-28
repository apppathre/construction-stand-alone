<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\NumberSeriesService;

/**
 * Shared list + save/get/delete behaviour for simple master screens.
 * Child controllers only describe their table, columns and fields in cfg().
 *
 * cfg keys: table, singular, subtitle, icon, view, columns, fields, refs, select, joins, order,
 *           filters, number{column,series}, hide[], softDelete,
 *           formPanel (drawer|modal; default drawer), drawerClass, modalClass
 */
abstract class MasterController extends BaseController
{
    protected MasterCrudService $crud;

    /** @return array<string,mixed> */
    abstract protected function cfg(): array;

    public function initController(
        \CodeIgniter\HTTP\RequestInterface $request,
        \CodeIgniter\HTTP\ResponseInterface $response,
        \Psr\Log\LoggerInterface $logger
    ) {
        parent::initController($request, $response, $logger);
        $this->crud = new MasterCrudService();
    }

    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $cfg  = $this->cfg();
        $rows = $this->rows($cfg);

        return $this->page($cfg['view'] ?? 'masters/crud', array_filter([
            'title'    => $cfg['title'] ?? null,
            'subtitle' => $cfg['subtitle'] ?? null,
            'icon'     => $cfg['icon'] ?? null,
        ], static fn ($v) => $v !== null) + [
            'cfg'          => $cfg,
            'rows'         => $rows,
            'base'         => site_url($this->acl['controller']),
            'summary'      => $this->summary($rows),
            'filterValues' => $this->filterValues($cfg),
            'canWrite'     => $this->can(self::ACL_WRITE),
            'canDelete'    => $this->can(self::ACL_APPROVE),
        ]);
    }

    public function get($id = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $row = $this->crud->get($this->cfg()['table'], (int) $id);
        if ($row === null) {
            return $this->jsonFail('Record not found.', 404);
        }
        foreach ($this->cfg()['hide'] ?? [] as $key) {
            unset($row[$key]);
        }

        return $this->jsonOk(['row' => $row]);
    }

    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }

        return $this->jsonOk(['rows' => $this->rows($this->cfg())]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $cfg = $this->cfg();
        $id  = (int) $this->request->getPost('id') ?: null;
        if ($id !== null && $this->crud->get($cfg['table'], $id) === null) {
            return $this->jsonFail('Record not found.', 404);
        }

        [$data, $error] = $this->collect($cfg, $id);
        if ($error !== null) {
            return $this->jsonFail($error, 422);
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $prepared = $this->prepare($data, $id, $cfg);
            if (is_string($prepared)) {
                $db->transRollback();

                return $this->jsonFail($prepared, 422);
            }
            foreach ($cfg['fields'] as $field) {
                if (! empty($field['virtual'])) {
                    unset($prepared[$field['name']]);
                }
            }
            if ($id === null && ! empty($cfg['number'])) {
                $prepared[$cfg['number']['column']] = (new NumberSeriesService())->nextNumber($cfg['number']['series']);
            }
            $newId = $this->crud->save($cfg['table'], $prepared, $id);
            $this->afterSave($newId, $prepared, $id === null, $data);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Master save failed: ' . $e->getMessage());

            return $this->jsonFail($e->getMessage(), 500);
        }

        return $this->jsonOk(['id' => $newId, 'message' => ($cfg['singular'] ?? 'Record') . ' saved.']);
    }

    /** Flip is_active for masters that support soft status (CSO Item Master toggle). */
    public function toggle()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $cfg = $this->cfg();
        $id  = (int) $this->request->getPost('id');
        if ($id <= 0 || ! $this->crud->hasColumn($cfg['table'], 'is_active')) {
            return $this->jsonFail('Status toggle is not available for this master.', 422);
        }
        $row = $this->crud->get($cfg['table'], $id);
        if ($row === null) {
            return $this->jsonFail('Record not found.', 404);
        }
        $next = ((int) ($row['is_active'] ?? 0) === 1) ? 0 : 1;
        $this->crud->save($cfg['table'], ['is_active' => $next], $id);

        return $this->jsonOk([
            'message'   => $next === 1 ? 'Activated.' : 'Deactivated.',
            'is_active' => $next,
        ]);
    }

    public function delete()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $cfg = $this->cfg();
        $id  = (int) $this->request->getPost('id');
        if ($id <= 0 || $this->crud->get($cfg['table'], $id) === null) {
            return $this->jsonFail('Record not found.', 404);
        }
        if ($message = $this->beforeDelete($id)) {
            return $this->jsonFail($message, 422);
        }

        if ($this->crud->isReferenced($cfg['refs'] ?? [], $id)) {
            if (($cfg['softDelete'] ?? true) && $this->crud->hasColumn($cfg['table'], 'is_active')) {
                $this->crud->save($cfg['table'], ['is_active' => 0], $id);

                return $this->jsonOk(['message' => 'Record is used by other documents, so it was deactivated instead of deleted.', 'soft' => true]);
            }

            return $this->jsonFail('Record is used by other documents and cannot be deleted.', 422);
        }

        try {
            $this->crud->delete($cfg['table'], $id);
        } catch (\Throwable $e) {
            return $this->jsonFail('Could not delete: ' . $e->getMessage(), 500);
        }

        return $this->jsonOk(['message' => 'Deleted.']);
    }

    // ----- hooks ------------------------------------------------------------

    /** @return array<string,mixed>|string data to persist, or an error message */
    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        return $data;
    }

    protected function afterSave(int $id, array $saved, bool $isNew, array $input): void
    {
    }

    protected function beforeDelete(int $id): ?string
    {
        return null;
    }

    /** @param list<array<string,mixed>> $rows */
    protected function afterRows(array $rows): array
    {
        return $rows;
    }

    /**
     * Optional KPI tiles shown above the table.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array{label:string,value:string}>
     */
    protected function summary(array $rows): array
    {
        return [];
    }

    // ----- internals --------------------------------------------------------

    /** @return list<array<string,mixed>> */
    protected function rows(array $cfg): array
    {
        $db = db_connect();
        $b  = $db->table($cfg['table'] . ' t')->select('t.*' . (! empty($cfg['select']) ? ', ' . $cfg['select'] : ''), false);
        foreach ($cfg['joins'] ?? [] as $join) {
            $b->join($join[0], $join[1], $join[2] ?? 'left');
        }
        foreach ($cfg['filters'] ?? [] as $filter) {
            $val = $this->request->getGet($filter['name']);
            if ($val === null || $val === '') {
                if (! array_key_exists('default', $filter)) {
                    continue;
                }
                $val = (string) $filter['default'];
            }
            if ($val !== '' && $val !== 'all') {
                $b->where($filter['column'], $val);
            }
        }
        $rows = $b->orderBy($cfg['order'] ?? 't.id DESC', '', false)->limit(1500)->get()->getResultArray();
        foreach ($rows as &$row) {
            foreach ($cfg['hide'] ?? [] as $key) {
                unset($row[$key]);
            }
        }
        unset($row);

        return $this->afterRows($rows);
    }

    /** @return array<string,string> */
    protected function filterValues(array $cfg): array
    {
        $out = [];
        foreach ($cfg['filters'] ?? [] as $filter) {
            $raw = $this->request->getGet($filter['name']);
            if ($raw === null || $raw === '') {
                $out[$filter['name']] = array_key_exists('default', $filter)
                    ? (string) $filter['default']
                    : '';
            } else {
                $out[$filter['name']] = (string) $raw;
            }
        }

        return $out;
    }

    /**
     * @return array{0:array<string,mixed>,1:?string}
     */
    protected function collect(array $cfg, ?int $id): array
    {
        $data = [];
        foreach ($cfg['fields'] as $field) {
            $name  = $field['name'];
            $label = $field['label'] ?? $name;
            $type  = $field['type'] ?? 'text';
            $raw   = $this->request->getPost($name);
            $null  = ! empty($field['null']);

            if (! empty($field['virtual']) || in_array($type, ['image', 'checklist', 'repeater', 'section'], true)) {
                continue;
            }
            if ($type === 'checkbox') {
                $data[$name] = in_array((string) $raw, ['1', 'on', 'true'], true) ? 1 : 0;
                continue;
            }

            $raw = is_string($raw) ? trim($raw) : $raw;
            if ($raw === null || $raw === '') {
                if ($type === 'password' && $id !== null) {
                    $data[$name] = '';
                    continue;
                }
                if (! empty($field['required']) && ! $null) {
                    return [[], $label . ' is required.'];
                }
                $data[$name] = $null ? null : (in_array($type, ['number', 'money', 'qty', 'percent'], true) ? 0 : ($field['default'] ?? ''));
                if ($type === 'select' && ! $null && ! empty($field['required'])) {
                    return [[], $label . ' is required.'];
                }
                if ($type === 'date' && $data[$name] === '') {
                    $data[$name] = null;
                }
                continue;
            }

            switch ($type) {
                case 'number':
                case 'money':
                case 'qty':
                case 'percent':
                    if (! is_numeric($raw)) {
                        return [[], $label . ' must be a number.'];
                    }
                    $value = (float) $raw;
                    if (isset($field['min']) && $value < $field['min']) {
                        return [[], $label . ' must be at least ' . $field['min'] . '.'];
                    }
                    if ($type === 'percent' && $value > 100) {
                        return [[], $label . ' cannot exceed 100.'];
                    }
                    $data[$name] = $value;
                    break;
                case 'date':
                    $d = \DateTime::createFromFormat('Y-m-d', (string) $raw);
                    if (! $d || $d->format('Y-m-d') !== $raw) {
                        return [[], $label . ' must be a valid date.'];
                    }
                    $data[$name] = $raw;
                    break;
                case 'select':
                    if (! empty($field['options']) && ! array_key_exists($raw, $field['options'])) {
                        return [[], $label . ' has an invalid selection.'];
                    }
                    $data[$name] = ($field['cast'] ?? 'int') === 'int' ? (int) $raw : (string) $raw;
                    break;
                case 'email':
                    if (! filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                        return [[], $label . ' must be a valid email.'];
                    }
                    $data[$name] = strtolower((string) $raw);
                    break;
                default:
                    $max = (int) ($field['max'] ?? 0);
                    if ($max > 0 && mb_strlen((string) $raw) > $max) {
                        return [[], $label . ' is too long (max ' . $max . ').'];
                    }
                    $data[$name] = (string) $raw;
            }

            if (! empty($field['unique']) && empty($field['virtual'])
                && $this->crud->isDuplicate($cfg['table'], $name, $data[$name], $id)) {
                return [[], $label . ' "' . $raw . '" already exists.'];
            }
        }

        return [$data, null];
    }
}
