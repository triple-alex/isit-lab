<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Search;


$options = getopt('', ['n::']);
$n = max(3, (int) ($options['n'] ?? 20));

$scenarios = [
    ['Дубровский', 'точное название'],
    ['войной', 'другая форма слова'],
    ['Дубровскиий', 'лишняя буква'],
    ['наказание преступление', 'обратный порядок'],
    ['Пушкин', 'автор'],
    ['стихах', 'жанр'],
    ['отцы и дети', 'фраза из названия'],
    ['Пушкин Толстой', 'два автора'],
    ['астрономия', 'нет совпадений'],
];

$bigScenarios = [
    ['маяк', 'слово в названии'],
    ['северный маяк', 'два слова'],
    ['северного маяка', 'другие формы слов'],
    ['путешестие', 'пропущена буква'],
    ['Лебедев', 'автор'],
    ['фантастика', 'жанр'],
    ['астрономия', 'нет совпадений'],
];

if (!Search::ping()) {
    echo "OpenSearch не отвечает. Проверьте: php bin/search-check.php\n";
    exit(1);
}
$total = (int) App\Core\Database::connection()->query('SELECT COUNT(*) FROM borrows')->fetchColumn();
if ($total >= 10000) {
    $scenarios = $bigScenarios;
}
echo "Выдач в базе: $total. Запросов на сценарий: $n.\n";

echo "\n| Запрос | Что проверяем | PostgreSQL: найдено | PostgreSQL, мс (медиана) | OpenSearch: найдено | OpenSearch, мс (медиана) | Лучший результат OpenSearch |\n";
echo "|--------|---------------|--------------------:|---------------:|--------------------:|---------------:|-----------------------------|\n";

$median = function (array $values): float {
    sort($values);
    $middle = intdiv(count($values), 2);
    return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
};


foreach ($scenarios as [$q, $what]) {
    try {
        Search::postgres($q);
        Search::search($q);

        $timesPg = $timesOs = [];
        for ($i = 0; $i < $n; $i++) {
            $t = hrtime(true);
            $pg = Search::postgres($q);
            $timesPg[] = (hrtime(true) - $t) / 1e6;

            $t = hrtime(true);
            $os = Search::search($q);
            $timesOs[] = (hrtime(true) - $t) / 1e6;
        }
    } catch (Throwable $e) {
        printf("| %s | %s | — | — | — | — | ошибка: %s |\n", $q, $what, $e->getMessage());
        continue;
    }
    $best = $os['results'][0]['title'] ?? '—';
    printf("| %s | %s | %d | %.2f | %d | %.2f | %s |\n", $q, $what, $pg['total'], $median($timesPg), $os['total'], $median($timesOs),
        mb_strlen($best) > 45 ? mb_substr($best, 0, 42) . '...' : $best);
}
