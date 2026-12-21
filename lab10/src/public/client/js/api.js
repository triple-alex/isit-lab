// Все запросы, кроме входа, требуют токен.
async function request(path, method = 'GET', body) {
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (path !== '/auth/login') {
    headers.Authorization = 'Bearer ' + localStorage.getItem('token');
  }

  let response;
  try {
    response = await fetch(API_BASE + '/api' + path, {
      method, headers, body: JSON.stringify(body)
    });
  } catch {
    throw new Error('Нет связи с сервером. Проверьте подключение и повторите.');
  }
  if (response.status === 204) return;

  const data = await response.json();
  if (!response.ok) {
    if (response.status === 401 && path !== '/auth/login') {
      showLogin('Сессия истекла. Войдите снова.');
    }
    const error = new Error(data.error || 'Ошибка сервера: ' + response.status);
    error.fields = data.errors || {};
    throw error;
  }
  return data;
}

function loadBorrows(status, text) {
  const params = new URLSearchParams({ status, q: text });
  return request('/borrows?' + params);
}
