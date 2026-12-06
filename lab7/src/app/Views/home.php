<h1>Главная</h1>

<div class="stats">
  <div class="card">
    <div class="stat-value"><?= e($total) ?></div>
    <div class="stat-label">Всего выдач</div>
  </div>
  <?php foreach (config('borrow_statuses') as $code => $label): ?>
    <div class="card">
      <div class="stat-value"><?= e($byStatus[$code]) ?></div>
      <div class="stat-label"><?= e($label) ?></div>
    </div>
  <?php endforeach; ?>
</div>

<p>Читателей: <strong><?= e($readersCount) ?></strong>. Перейдите к <a href="/borrows">списку выдач</a> или <a href="/readers">списку читателей</a>.</p>
