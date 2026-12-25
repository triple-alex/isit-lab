const searchForm = document.getElementById('fts');
const searchReader = document.getElementById('fts-reader');
const searchResults = document.getElementById('fts-results');
const searchInfo = document.getElementById('fts-info');
const searchPages = document.getElementById('fts-pages');
const prevPage = document.getElementById('fts-prev');
const nextPage = document.getElementById('fts-next');
const pageSize = 5;
let searchOffset = 0;
let searchVersion = 0;

function clearSearch() {
  searchVersion++;
  searchForm.reset();
  searchResults.replaceChildren();
  searchInfo.textContent = '';
  searchPages.hidden = true;
}

// В подсветке разрешены только метки совпадений. Остальной текст выводится как текст.
function searchField(item, key) {
  const field = document.createElement(key === 'title' ? 'strong' : 'span');
  const fragment = item.highlight[key];
  if (!fragment) {
    field.textContent = item[key];
    return field;
  }
  fragment.split(/<\/?mark>/).forEach((part, i) => {
    const node = document.createElement(i % 2 ? 'mark' : 'span');
    node.textContent = part.replaceAll('&lt;', '<').replaceAll('&gt;', '>').replaceAll('&quot;', '"')
      .replaceAll('&#x27;', "'").replaceAll('&#x2F;', '/').replaceAll('&amp;', '&');
    field.append(node);
  });
  return field;
}

async function findBorrows(offset) {
  const version = ++searchVersion;
  const params = new URLSearchParams({
    q: document.getElementById('fts-query').value.trim(),
    status: document.getElementById('fts-status').value,
    limit: pageSize, offset
  });
  if (searchReader.value) params.set('reader_id', searchReader.value);
  searchResults.replaceChildren();
  searchInfo.textContent = 'Поиск...';
  searchPages.hidden = true;
  try {
    const data = await request('/search?' + params);
    if (version !== searchVersion) return;
    const source = data.engine === 'postgres' ? 'PostgreSQL (поиск только по названию)' : 'OpenSearch';
    searchInfo.textContent = source + ' · ' + data.took_ms + ' мс · ' + (data.message || 'Найдено: ' + data.total);
    for (const item of data.results) {
      const row = document.createElement('div');
      row.append('№' + item.id + ' · ', searchField(item, 'title'), ' · ', searchField(item, 'author'),
        ' · ', searchField(item, 'genre'), document.createElement('br'),
        'Читатель №' + item.reader_id + ' · ' + STATUS_NAMES[item.status] + ' · Срок возврата: ' + item.due_date.split('-').reverse().join('.'));
      searchResults.append(row);
    }
    searchOffset = offset;
    searchPages.hidden = data.total <= pageSize && !offset;
    prevPage.disabled = !offset;
    nextPage.disabled = offset + pageSize >= Math.min(data.total, 10000);
  } catch (error) {
    if (version === searchVersion) searchInfo.textContent = error.fields?.q || error.message;
  }
}

searchForm.addEventListener('submit', event => {
  event.preventDefault();
  findBorrows(0);
});
searchForm.addEventListener('input', () => {
  searchVersion++;
  searchPages.hidden = true;
  searchInfo.textContent = '';
  searchResults.replaceChildren();
});
prevPage.onclick = () => findBorrows(searchOffset - pageSize);
nextPage.onclick = () => findBorrows(searchOffset + pageSize);
