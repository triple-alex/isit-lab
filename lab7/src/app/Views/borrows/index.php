<?php $statusNames = config('borrow_statuses'); ?>
<h1>Выдачи книг</h1>

<p class="filters">
  Показать:
  <a href="/borrows" class="<?= $status === '' ? 'active' : '' ?>">Все</a>
  <?php foreach ($statusNames as $code => $name): ?>
    <a href="/borrows?status=<?= e($code) ?>" class="<?= $status === $code ? 'active' : '' ?>"><?= e($name) ?></a>
  <?php endforeach; ?>
</p>

<?php if (!$borrows): ?>
  <p class="empty">Выдачи не найдены.</p>
<?php else: ?>
  <table>
    <thead>
      <tr><th>№</th><th>Книга</th><th>Читатель</th><th>Срок возврата</th><th>Состояние</th></tr>
    </thead>
    <tbody>
      <?php foreach ($borrows as $borrow): ?>
        <tr>
          <td><?= e($borrow['id']) ?></td>
          <td><a href="/borrows/<?= e($borrow['id']) ?>"><?= e($borrow['book_title']) ?></a></td>
          <td><?= e($readerNames[$borrow['reader_id']]) ?></td>
          <td><?= e($borrow['due_date']) ?></td>
          <td><span class="badge badge-<?= e($borrow['status']) ?>"><?= e($statusNames[$borrow['status']]) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
