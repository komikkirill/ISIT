async function request(path, method = 'GET', data) {
  const token = localStorage.getItem('token');
  const headers = { Accept: 'application/json' };
  if (data) headers['Content-Type'] = 'application/json';
  if (token && path !== '/auth/login') headers.Authorization = 'Bearer ' + token;
  let response;
  try {
    response = await fetch(API_BASE + path, { method, headers, body: JSON.stringify(data) });
  } catch {
    throw new Error('Нет связи с сервером. Проверьте подключение и повторите попытку');
  }
  if (response.status === 204) return;
  const result = await response.json().catch(() => null);
  if (response.ok && result !== null) {
    if (path.startsWith('/bookings?')) {
      return { rows: result, total: Number(response.headers.get('X-Total-Count')) };
    }
    return result;
  }
  const messages = {
    400: 'Некорректный запрос',
    401: path === '/auth/login' ? 'Неверный email или пароль' : 'Сессия истекла. Войдите снова',
    403: 'Недостаточно прав для этого действия',
    404: 'Запись не найдена',
    500: 'Ошибка сервера. Попробуйте позже',
    503: 'База данных недоступна'
  };
  const error = new Error(messages[response.status] || result?.error || messages[500]);
  error.status = response.status;
  error.fields = result?.errors || {};
  if (response.status === 401 && path !== '/auth/login' && token === localStorage.getItem('token')) {
    showLogin(error.message);
  }
  throw error;
}
