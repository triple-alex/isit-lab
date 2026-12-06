<?php $statusNames = config('borrow_statuses'); ?>
<p><a href="/readers">← К списку читателей</a></p>

<div class="card">
  <h1><?= e($reader['name']) ?></h1>
  <p>Читательский билет №<?= e($reader['card_number']) ?></p>
</div>

<h2>Выдачи читателя (<?= count($borrows) ?>)</h2>

<?php if (!$borrows): ?>
  <p class="empty">У читателя пока нет выдач.</p>
<?php else: ?>
  <ul class="list">
    <?php foreach ($borrows as $borrow): ?>
      <li>
        <a href="/borrows/<?= e($borrow['id']) ?>"><?= e($borrow['book_title']) ?></a>
        <span class="badge badge-<?= e($borrow['status']) ?>"><?= e($statusNames[$borrow['status']]) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
