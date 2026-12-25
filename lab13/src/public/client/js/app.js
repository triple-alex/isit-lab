// Элементы страницы
const borrowForm = document.getElementById('borrow-form');
const bookInput = document.getElementById('book-title');
const readerInput = document.getElementById('reader-name');
const dateInput = document.getElementById('due-date');
const statusFilter = document.getElementById('status-filter');
const searchInput = document.getElementById('search-input');
const refreshButton = document.getElementById('refresh-button');
const infoBox = document.getElementById('info');
const borrowTable = document.getElementById('borrow-table');
const borrowBody = document.getElementById('borrow-body');
const counter = document.getElementById('counter');

const STATUS_NAMES = {
  issued: 'На руках',
  overdue: 'Просрочена',
  returned: 'Возвращена'
};

const loginScreen = document.getElementById('login-screen');
const mainScreen = document.getElementById('main-screen');
const loginForm = document.getElementById('login-form');
const loginError = document.getElementById('error-login');
const password = document.getElementById('login-password');
let user;
let lastRequest = 0;
let searchTimer;

// Вспомогательные функции
function showInfo(text, isError) {
  infoBox.textContent = text;
  infoBox.className = isError ? 'message error-message' : 'message';
  infoBox.hidden = false;
}

function updateCounter() {
  const count = borrowBody.children.length;
  counter.textContent = count;
  borrowTable.hidden = (count === 0);
}

function addCell(row, text) {
  const cell = document.createElement('td');
  cell.textContent = text;
  row.appendChild(cell);
  return cell;
}

// Создание строки и кнопок действий
function createBorrowRow(borrow) {
  const row = document.createElement('tr');
  addCell(row, borrow.id);
  addCell(row, borrow.book_title);
  addCell(row, borrow.reader_name);
  addCell(row, borrow.due_date.split('-').reverse().join('.'));
  addCell(row, STATUS_NAMES[borrow.status]);

  row.setAttribute('data-id', borrow.id);
  row.dataset.status = borrow.status;
  row.dataset.dueDate = borrow.due_date;
  row.classList.toggle('returned', borrow.status === 'returned');
  row.classList.toggle('overdue', borrow.status === 'overdue');

  const actions = document.createElement('td');
  const returnButton = document.createElement('button');
  returnButton.type = 'button';
  returnButton.textContent = borrow.status === 'returned' ? 'Отменить возврат' : 'Отметить возврат';
  returnButton.setAttribute('title', returnButton.textContent);
  returnButton.addEventListener('click', onReturnClick);
  actions.appendChild(returnButton);

  if (user.role === 'admin') {
    const deleteButton = document.createElement('button');
    deleteButton.type = 'button';
    deleteButton.textContent = 'Удалить';
    deleteButton.className = 'danger';
    deleteButton.addEventListener('click', onDeleteClick);
    actions.appendChild(deleteButton);
  }
  row.appendChild(actions);
  return row;
}


async function onReturnClick(event) {
  const button = event.currentTarget;
  const { id, status, dueDate } = button.closest('tr').dataset;
  const undo = status === 'returned';
  let next = 'returned';
  if (undo) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    next = new Date(dueDate + 'T00:00:00') < today ? 'overdue' : 'issued';
  }
  button.disabled = true;
  try {
    await request('/borrows/' + id, 'PATCH', { status: next });
    await refreshList(undo ? 'Отметка о возврате отменена' : 'Возврат отмечен');
  } catch (error) {
    showInfo(error.message, true);
  } finally {
    button.disabled = false;
  }
}

async function onDeleteClick(event) {
  const id = event.currentTarget.closest('tr').dataset.id;
  if (!confirm('Удалить выдачу №' + id + '?')) return;
  try {
    await request('/borrows/' + id, 'DELETE');
    await refreshList('Выдача удалена');
  } catch (error) {
    showInfo(error.message, true);
  }
}

const errors = {
  book_id: document.getElementById('error-book'),
  reader_id: document.getElementById('error-reader'),
  due_date: document.getElementById('error-date')
};

function clearErrors() {
  for (const field of Object.values(errors)) field.textContent = '';
}

async function onFormSubmit(event) {
  event.preventDefault();
  clearErrors();
  const button = borrowForm.querySelector('button');
  button.disabled = true;
  try {
    const item = await request('/borrows', 'POST', {
      book_id: Number(bookInput.value),
      reader_id: Number(readerInput.value),
      due_date: dateInput.value
    });
    borrowForm.reset();
    statusFilter.value = '';
    searchInput.value = '';
    await refreshList('Выдача №' + item.id + ' оформлена');
  } catch (error) {
    for (const key in error.fields) {
      if (errors[key]) errors[key].textContent = error.fields[key];
    }
    showInfo(error.message, true);
  } finally {
    button.disabled = false;
  }
}

async function refreshList(message) {
  const number = ++lastRequest;
  showInfo('Загрузка...', false);
  try {
    const items = await loadBorrows(statusFilter.value, searchInput.value.trim());
    if (number !== lastRequest) return;
    borrowBody.replaceChildren(...items.map(createBorrowRow));
    updateCounter();
    showInfo(message || (items.length ? 'Загружено выдач: ' + items.length : 'Выдачи не найдены'), false);
  } catch (error) {
    if (number === lastRequest) showInfo(error.message, true);
  }
}

function showLogin(message = '') {
  clearSearch();
  localStorage.removeItem('token');
  user = null;
  lastRequest++;
  clearTimeout(searchTimer);
  borrowBody.replaceChildren();
  bookInput.replaceChildren();
  readerInput.replaceChildren();
  borrowForm.reset();
  clearErrors();
  searchInput.value = '';
  statusFilter.value = '';
  mainScreen.hidden = true;
  loginScreen.hidden = false;
  password.value = '';
  clearLoginErrors();
  loginError.textContent = message;
}

async function openLibrary(profile) {
  const [books, readers] = await Promise.all([request('/books'), request('/readers')]);
  searchReader.replaceChildren(new Option('Все читатели', ''));
  for (const reader of readers) searchReader.add(new Option(reader.name, reader.id));
  user = profile;
  const role = user.role === 'admin' ? 'Администратор' : 'Библиотекарь';
  document.getElementById('user-name').textContent = user.name + ' · ' + role;
  bookInput.replaceChildren(new Option('Выберите книгу', ''));
  readerInput.replaceChildren(new Option('Выберите читателя', ''));
  for (const book of books) bookInput.add(new Option(book.title, book.id));
  for (const reader of readers) readerInput.add(new Option(reader.name, reader.id));
  loginScreen.hidden = true;
  mainScreen.hidden = false;
  await refreshList();
}

function clearLoginErrors() {
  document.getElementById('error-email').textContent = '';
  document.getElementById('error-password').textContent = '';
  loginError.textContent = '';
}

loginForm.addEventListener('submit', async event => {
  event.preventDefault();
  const button = document.getElementById('login-button');
  button.disabled = true;
  clearLoginErrors();
  try {
    const session = await request('/auth/login', 'POST', {
      email: document.getElementById('login-email').value.trim(),
      password: password.value
    });
    localStorage.setItem('token', session.token);
    password.value = '';
    await openLibrary(session.user);
  } catch (error) {
    if (error.fields?.email || error.fields?.password) {
      document.getElementById('error-email').textContent = error.fields.email || '';
      document.getElementById('error-password').textContent = error.fields.password || '';
    } else {
      loginError.textContent = error.message;
    }
  } finally {
    button.disabled = false;
  }
});

document.getElementById('logout-button').addEventListener('click', async () => {
  try {
    await request('/auth/logout', 'POST');
    showLogin();
  } catch (error) {
    showInfo(error.message, true);
  }
});

borrowForm.addEventListener('submit', onFormSubmit);
refreshButton.addEventListener('click', () => refreshList());
statusFilter.addEventListener('change', () => refreshList());
searchInput.addEventListener('input', () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => refreshList(), 250);
});

if (localStorage.getItem('token')) {
  loginScreen.hidden = true;
  request('/auth/me').then(openLibrary).catch(error => {
    loginScreen.hidden = false;
    if (!loginError.textContent) loginError.textContent = error.message;
  });
}
