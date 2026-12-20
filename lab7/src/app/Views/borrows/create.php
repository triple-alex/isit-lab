<h1>Оформление выдачи</h1>

<form action="/borrows" method="post" class="card form">
  <label for="book_title">Название книги</label>
  <input id="book_title" type="text" name="book_title" value="<?= e($old['book_title'] ?? '') ?>">
  <?php if (isset($errors['book_title'])): ?><div class="error"><?= e($errors['book_title']) ?></div><?php endif; ?>

  <label for="reader_id">Читатель</label>
  <select id="reader_id" name="reader_id">
    <option value="">Выберите читателя</option>
    <?php foreach ($readers as $reader): ?>
      <option value="<?= e($reader['id']) ?>" <?= ($old['reader_id'] ?? null) === $reader['id'] ? 'selected' : '' ?>>
        <?= e($reader['name']) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <?php if (isset($errors['reader_id'])): ?><div class="error"><?= e($errors['reader_id']) ?></div><?php endif; ?>

  <label for="due_date">Срок возврата</label>
  <input id="due_date" type="date" name="due_date" value="<?= e($old['due_date'] ?? '') ?>">
  <?php if (isset($errors['due_date'])): ?><div class="error"><?= e($errors['due_date']) ?></div><?php endif; ?>

  <p><button type="submit" class="btn">Оформить выдачу</button> <a href="/borrows">Отмена</a></p>
</form>
