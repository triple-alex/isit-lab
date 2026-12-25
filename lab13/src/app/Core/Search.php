<?php

declare(strict_types=1);

namespace App\Core;

final class Search
{
    public static function alias(): string
    {
        return config('search')['index'];
    }


    public static function request(string $method, string $path, array|string|null $body = null, array $query = []): array
    {
        $c = config('search');
        $url = $c['url'] . $path . ($query ? '?' . http_build_query($query) : '');

        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: ' . (is_string($body) ? 'application/x-ndjson' : 'application/json');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => $c['connect_timeout'],
            CURLOPT_TIMEOUT        => $c['timeout'],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $text = curl_exec($ch);
        if ($text === false) {
            $error = curl_error($ch);
            throw new \RuntimeException('Поиск недоступен: OpenSearch не отвечает (' . $c['url'] . '): ' . $error, 503);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return ['status' => $status, 'json' => json_decode($text, true)];
    }

    public static function ping(): bool
    {
        try {
            $r = self::request('GET', '/');
            return $r['status'] === 200 && isset($r['json']['version']['number']);
        } catch (\RuntimeException $e) {
            return false;
        }
    }

    public static function version(): string
    {
        try {
            return (string) (self::request('GET', '/')['json']['version']['number'] ?? '?');
        } catch (\RuntimeException $e) {
            return '?';
        }
    }


    public static function mapping(): array
    {
        return [
            'settings' => [
                'number_of_shards'   => 1,
                'number_of_replicas' => 0,
            ],
            'mappings' => [
                'properties' => [
                    'id'            => ['type' => 'integer'],
                    'title'         => [
                        'type'     => 'text',
                        'analyzer' => 'russian',
                        'fields'   => ['raw' => ['type' => 'keyword', 'ignore_above' => 256]],
                    ],
                    'genre'         => ['type' => 'text', 'analyzer' => 'russian'],
                    'author'        => ['type' => 'text', 'analyzer' => 'russian'],
                    'reader_id'     => ['type' => 'integer'],
                    'status'        => ['type' => 'keyword'],
                    'book_id'       => ['type' => 'integer'],
                    'due_date'      => ['type' => 'date', 'format' => 'yyyy-MM-dd'],
                ],
            ],
        ];
    }

    public static function createIndex(string $name): void
    {
        $r = self::request('PUT', '/' . $name, self::mapping());
        if ($r['status'] !== 200) {
            throw new \RuntimeException('Не удалось создать индекс «' . $name . '»: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
    }

    public static function bulk(array $docs, string $index): void
    {
        $lines = [];
        foreach ($docs as $doc) {
            $lines[] = json_encode(['index' => ['_id' => $doc['id']]]);
            $lines[] = json_encode($doc, JSON_UNESCAPED_UNICODE);
        }
        $params = $index === self::alias() ? ['require_alias' => 'true'] : [];
        $r = self::request('POST', '/' . $index . '/_bulk', implode("\n", $lines) . "\n", $params);
        if ($r['status'] !== 200 || !empty($r['json']['errors'])) {
            $reason = 'код ' . $r['status'];
            foreach ($r['json']['items'] ?? [] as $item) {
                if (isset($item['index']['error'])) {
                    $reason = $item['index']['error']['reason'] ?? $reason;
                    break;
                }
            }
            throw new \RuntimeException('Пакетная загрузка не удалась: ' . $reason, 502);
        }
    }

    public static function reindexAll(int $batchSize = 500): array
    {
        $started = microtime(true);
        $new = self::alias() . '_v' . (int) (microtime(true) * 1000);
        self::createIndex($new);

        try {
            self::request('PUT', '/' . $new . '/_settings', ['index' => ['refresh_interval' => '-1']]);
            $count = 0;
            $batch = [];
            $lastId = 0;
            $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.id > :last ORDER BY t.id LIMIT ' . $batchSize);
            do {
                $stmt->execute(['last' => $lastId]);
                $rows = $stmt->fetchAll();
                if ($rows) {
                    self::bulk(array_map([self::class, 'document'], $rows), $new);
                    $lastId = (int) end($rows)['id'];
                    $count += count($rows);
                }
            } while (count($rows) === $batchSize);
            self::request('PUT', '/' . $new . '/_settings', ['index' => ['refresh_interval' => '1s']]);
            self::request('POST', '/' . $new . '/_refresh');

            $old = [];
            $removed = [];
            $r = self::request('GET', '/_alias/' . self::alias());
            if ($r['status'] === 200) {
                $old = array_keys($r['json']);
            }
            $actions = [['add' => ['index' => $new, 'alias' => self::alias()]]];
            foreach ($old as $name) {
                $actions[] = ['remove' => ['index' => $name, 'alias' => self::alias()]];
            }
            $r = self::request('POST', '/_aliases', ['actions' => $actions]);
            if ($r['status'] !== 200) {
                throw new \RuntimeException('Не удалось переключить псевдоним: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
            }
            $r = self::request('GET', '/_cat/indices/' . self::alias() . '_v*?format=json');
            $leftovers = $r['status'] === 200 ? array_column($r['json'], 'index') : [];
            foreach (array_unique(array_merge($old, $leftovers)) as $name) {
                if ($name !== $new) {
                    self::request('DELETE', '/' . $name);
                    $removed[] = $name;
                }
            }
        } catch (\Throwable $e) {
            try {
                self::request('DELETE', '/' . $new);
            } catch (\Throwable $ignored) {
            }
            throw $e;
        }
        return ['index' => $new, 'count' => $count, 'seconds' => microtime(true) - $started, 'removed' => $removed];
    }


    public static function document(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'title'         => $row['title'],
            'genre'         => $row['genre'],
            'reader_id'     => (int) $row['reader_id'],
            'author'        => $row['author'],
            'status'        => $row['status'],
            'book_id'       => $row['book_id'],
            'due_date'      => $row['due_date'],
        ];
    }

    private const SELECT = "SELECT t.id, t.book_id, t.reader_id, t.status, t.due_date, b.title, b.genre,
        (SELECT string_agg(a.name, ', ' ORDER BY a.id) FROM authors a
         JOIN book_authors ba ON ba.author_id = a.id WHERE ba.book_id = b.id) AS author
        FROM borrows t JOIN books b ON t.book_id = b.id";

    public static function postgres(string $q, string $status = '', ?int $readerId = null, int $limit = 10, int $offset = 0): array
    {
        $where = ' WHERE b.title ILIKE :q';
        $params = ['q' => '%' . $q . '%'];
        if ($status !== '') {
            $where .= ' AND t.status = :status';
            $params['status'] = $status;
        }
        if ($readerId !== null) {
            $where .= ' AND t.reader_id = :reader';
            $params['reader'] = $readerId;
        }
        $db = Database::connection();
        $count = $db->prepare('SELECT count(*) FROM borrows t JOIN books b ON t.book_id = b.id' . $where);
        $count->execute($params);
        $stmt = $db->prepare(self::SELECT . $where . ' ORDER BY t.id LIMIT :limit OFFSET :offset');
        $stmt->execute($params + ['limit' => $limit, 'offset' => $offset]);
        $rows = array_map(fn($row) => self::formatHit(['_source' => self::document($row)]), $stmt->fetchAll());
        return ['total' => (int) $count->fetchColumn(), 'results' => $rows];
    }

    public static function borrowDocument(int $borrowId): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.id = :id');
        $stmt->execute(['id' => $borrowId]);
        $row = $stmt->fetch();
        return $row ? self::document($row) : null;
    }

    public static function bookDocuments(int $bookId): array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.book_id = :id ORDER BY t.id');
        $stmt->execute(['id' => $bookId]);
        return array_map([self::class, 'document'], $stmt->fetchAll());
    }

    public static function indexDocument(array $doc): void
    {
        $r = self::request('PUT', '/' . self::alias() . '/_doc/' . $doc['id'], $doc, ['refresh' => 'wait_for', 'require_alias' => 'true']);
        if (!in_array($r['status'], [200, 201], true)) {
            throw new \RuntimeException('Не удалось проиндексировать выдачу №' . $doc['id'] . ': ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
    }

    public static function deleteDocument(int $borrowId): void
    {
        $r = self::request('DELETE', '/' . self::alias() . '/_doc/' . $borrowId, null, ['refresh' => 'wait_for']);
        if (!in_array($r['status'], [200, 404], true)) {
            throw new \RuntimeException('Не удалось удалить выдачу №' . $borrowId . ' из поиска: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
    }


    public static function search(string $q, string $status = '', ?int $readerId = null, int $limit = 10, int $offset = 0): array
    {
        $filter = [];
        if ($status !== '') {
            $filter[] = ['term' => ['status' => $status]];
        }
        if ($readerId !== null) {
            $filter[] = ['term' => ['reader_id'     => $readerId]];
        }

        $body = [
            'from'             => $offset,
            'size'             => $limit,
            'track_total_hits' => true,
            'query' => ['bool' => [
                'must' => [[
                    'multi_match' => [
                        'query'     => $q,
                        'fields'    => ['title^3', 'author^2', 'genre'],
                        'fuzziness' => 'AUTO',
                    ],
                ]],
                'filter' => $filter,
            ]],
            'sort' => [['_score' => 'desc'], ['id' => 'asc']],
            'highlight' => [
                'encoder'   => 'html',
                'pre_tags'  => ['<mark>'],
                'post_tags' => ['</mark>'],
                'fields'    => [
                    'title'         => ['number_of_fragments' => 0],
                    'author'        => ['number_of_fragments' => 0],
                    'genre'         => ['number_of_fragments' => 1, 'fragment_size' => 150],
                ],
            ],
        ];
        $r = self::request('POST', '/' . self::alias() . '/_search', $body);
        if ($r['status'] === 503) {
            throw new \RuntimeException('OpenSearch недоступен', 503);
        }
        if ($r['status'] !== 200) {
            throw new \RuntimeException('Поиск вернул ошибку: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
        return [
            'total'   => (int) $r['json']['hits']['total']['value'],
            'took'    => (int) $r['json']['took'],
            'results' => array_map([self::class, 'formatHit'], $r['json']['hits']['hits']),
        ];
    }

    public static function formatHit(array $hit): array
    {
        $doc = $hit['_source'];
        return [
            'id'            => $doc['id'],
            'title'         => $doc['title'],
            'genre'         => $doc['genre'],
            'status'        => $doc['status'],
            'book_id'       => $doc['book_id'],
            'reader_id'     => $doc['reader_id'],
            'author'        => $doc['author'],
            'due_date'      => $doc['due_date'],
            'score'         => isset($hit['_score']) ? round((float) $hit['_score'], 3) : null,
            'highlight'     => (object) array_map(fn(array $parts): string => implode(' … ', $parts), $hit['highlight'] ?? []),
        ];
    }
}
