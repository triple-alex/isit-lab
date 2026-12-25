<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Search;

final class SearchIndexJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        if (isset($payload['book_id'])) {
            $docs = Search::bookDocuments((int) $payload['book_id']);
            if ($docs) {
                Search::bulk($docs, Search::alias());
                Search::request('POST', '/' . Search::alias() . '/_refresh');
            }
            return;
        }

        $borrowId = (int) $payload['borrow_id'];
        $doc = Search::borrowDocument($borrowId);
        if ($doc === null) {
            Search::deleteDocument($borrowId);
        } else {
            Search::indexDocument($doc);
        }
    }
}
