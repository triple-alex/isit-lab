<h1>Читатели</h1>

<div class="grid">
  <?php foreach ($readers as $reader): ?>
    <div class="card">
      <h3><a href="/readers/<?= e($reader['id']) ?>"><?= e($reader['name']) ?></a></h3>
      <p>Читательский билет №<?= e($reader['card_number']) ?></p>
    </div>
  <?php endforeach; ?>
</div>
