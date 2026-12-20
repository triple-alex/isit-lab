<?php $statusNames = config('borrow_statuses'); ?>
<p><a href="/borrows">← К списку выдач</a></p>

<div class="card">
  <h1><?= e($borrow['book_title']) ?></h1>
  <dl class="meta">
    <dt>Номер</dt><dd><?= e($borrow['id']) ?></dd>
    <dt>Читатель</dt><dd><a href="/readers/<?= e($reader['id']) ?>"><?= e($reader['name']) ?></a></dd>
    <dt>Срок возврата</dt><dd><?= e($borrow['due_date']) ?></dd>
    <dt>Состояние</dt><dd><span class="badge badge-<?= e($borrow['status']) ?>"><?= e($statusNames[$borrow['status']]) ?></span></dd>
  </dl>
</div>
