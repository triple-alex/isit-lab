<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Core\Search;

final class SearchApiController
{
    public function index(): void
    {
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $readerId = is_string($_GET['reader_id'] ?? null) && ctype_digit($_GET['reader_id']) ? (int) $_GET['reader_id'] : null;
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 100) : 10;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;
        if (isset($_GET['reader_id']) && (!$readerId || $readerId > 2147483647)) {
            json_error('Ошибка проверки данных', 422, ['reader_id' => 'Укажите номер читателя']);
        }
        if ($offset > 10000 - $limit) {
            json_error('Ошибка проверки данных', 422, ['offset' => 'Сузьте условия поиска']);
        }
        if ($status !== '' && !in_array($status, ['issued', 'overdue', 'returned'], true)) {
            json_error('Ошибка проверки данных', 422, ['status' => 'Статус: issued, overdue или returned']);
        }

        if ($q === '') {
            json_error('Ошибка проверки данных', 422, ['q' => 'Введите поисковый запрос']);
        }

        $started = microtime(true);
        $found = $this->find($q, $status, $readerId, $limit, $offset);
        $ms = (int) round((microtime(true) - $started) * 1000);

        $payload = [
            'query'   => $q,
            'engine'  => $found['engine'],
            'total'   => $found['total'],
            'took_ms' => $ms,
            'message' => $found['total'] === 0 ? 'По запросу «' . $q . '» ничего не найдено. Попробуйте другие слова или уберите фильтры.' : null,
            'results' => $found['results'],
        ];

        Events::log('search', 'Поиск: «' . mb_substr($q, 0, 100) . '» (найдено: ' . $found['total'] . ')', [
            'details' => ['q' => mb_substr($q, 0, 200), 'found' => $found['total'], 'took_ms' => $ms, 'engine' => $found['engine'], 'status' => $status, 'reader_id' => $readerId],
        ]);

        header('X-Total-Count: ' . $payload['total']);
        header('X-Search-Engine: ' . $payload['engine']);
        json_response($payload);
    }

    private function find(string $q, string $status, ?int $readerId, int $limit, int $offset): array
    {
        $forced = config('debug') && ($_SERVER['HTTP_X_SEARCH_MODE'] ?? '') === 'postgres';
        if (!$forced && config('search')['enabled']) {
            try {
                return ['engine' => 'opensearch'] + Search::search($q, $status, $readerId, $limit, $offset);
            } catch (\RuntimeException $e) {
                if ($e->getCode() !== 503) {
                    throw $e;
                }
                error_log('Поиск: OpenSearch недоступен, ищу в PostgreSQL: ' . $e->getMessage());
            }
        }
        return ['engine' => 'postgres'] + Search::postgres($q, $status, $readerId, $limit, $offset);
    }
}
