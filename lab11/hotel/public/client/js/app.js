// app.js — клиентская логика страницы бронирований гостиницы

const bookingForm   = document.getElementById('booking-form');
const statusFilter  = document.getElementById('status-filter');
const searchInput   = document.getElementById('search-input');
const refreshButton = document.getElementById('refresh-button');
const infoBox       = document.getElementById('info');
const bookingTable  = document.getElementById('booking-table');
const bookingBody   = document.getElementById('booking-body');
const counter       = document.getElementById('counter');

const STATUS_NAMES   = { new: 'Ожидает', in_progress: 'Подтверждена', done: 'Завершена' };

function showInfo(text, isError) {
  infoBox.textContent = text;
  infoBox.className = isError ? 'message error-message' : 'message';
  infoBox.hidden = false;
}

function updateCounter() {
  const count = bookingBody.children.length;
  counter.textContent = count;
  bookingTable.hidden = (count === 0);
}

function addCell(row, text) {
  const cell = document.createElement('td');
  cell.textContent = text;
  row.appendChild(cell);
  return cell;
}

const el = id => document.getElementById(id);
const editor = el('editor');
const login = el('login');
const main = document.querySelector('main');
let user;
let revision = 0;
let offset = 0;
const limit = 100;
let timer;

function showLogin(message = '') {
  revision++;
  clearTimeout(timer);
  user = null;
  localStorage.removeItem('token');
  clearErrors();
  el('password').value = '';
  el('login-error').textContent = message;
  editor.close();
  el('confirm').close();
  bookingBody.replaceChildren();
  main.hidden = true;
  login.hidden = false;
}

function clearErrors() {
  document.querySelectorAll('.error').forEach(node => node.textContent = '');
}

async function run(button, action, errorBox = infoBox) {
  button.disabled = true;
  try {
    await action();
  } catch (error) {
    if (error.status === 422) {
      for (const [key, message] of Object.entries(error.fields)) {
        (el('error-' + key) || errorBox).textContent = message;
      }
    } else if (errorBox === infoBox) {
      showInfo(error.message, true);
    } else {
      errorBox.textContent = error.message;
    }
  } finally {
    button.disabled = false;
  }
}

async function openList(profile) {
  user = profile;
  el('user').textContent = user.name + ' · ' + (user.role === 'admin' ? 'Администратор' : 'Оператор');
  login.hidden = true;
  main.hidden = false;
  searchInput.value = statusFilter.value = '';
  el('sort').value = '-id';
  offset = 0;
  await refreshList();
}

login.onsubmit = event => {
  event.preventDefault();
  clearErrors();
  run(login.querySelector('button'), async () => {
    const result = await request('/auth/login', 'POST', {
      email: el('email').value.trim(), password: el('password').value
    });
    localStorage.setItem('token', result.token);
    el('password').value = '';
    await openList(result.user);
  }, el('login-error'));
};

el('logout').onclick = () => run(el('logout'), async () => {
  await request('/auth/logout', 'POST');
  showLogin();
});

const dateText = date => date.split('-').reverse().join('.');

function createBookingRow(booking) {
  const row = document.createElement('tr');
  addCell(row, booking.id);
  addCell(row, booking.guest_name);
  addCell(row, booking.room_title);
  addCell(row, dateText(booking.check_in));
  addCell(row, dateText(booking.check_out));
  const badge = document.createElement('span');
  badge.className = booking.status;
  badge.textContent = STATUS_NAMES[booking.status];
  addCell(row, '').append(badge);

  const actions = addCell(row, '');
  function action(title, handler, style = '') {
    const button = document.createElement('button');
    button.textContent = title;
    button.className = style;
    button.onclick = () => run(button, handler);
    actions.append(button);
  }
  action('Изменить', () => openEditor(booking));
  const done = booking.status === 'done';
  action(done ? 'Вернуть' : 'Завершить', async () => {
    await request('/bookings/' + booking.id, 'PATCH', { status: done ? 'new' : 'done' });
    await refreshList('Статус брони №' + booking.id + ' изменён');
  });
  if (user.role === 'admin') {
    action('Удалить', () => {
      el('details').textContent = '№' + booking.id + ' · ' + booking.guest_name + ' · ' + booking.room_title;
      el('confirm').showModal();
      el('delete').onclick = () => run(el('delete'), async () => {
        el('confirm').close();
        await request('/bookings/' + booking.id, 'DELETE');
        await refreshList('Бронь №' + booking.id + ' удалена');
      });
    }, 'danger');
  }
  return row;
}

async function refreshList(message = '') {
  if (!user) return;
  const current = ++revision;
  const params = new URLSearchParams({
    q: searchInput.value.trim(), status: statusFilter.value, sort: el('sort').value, limit, offset
  });
  showInfo('Загрузка…');
  try {
    const { rows, total } = await request('/bookings?' + params);
    if (revision !== current) return;
    if (!rows.length && offset > 0) {
      offset = Math.max(0, Math.ceil(total / limit) - 1) * limit;
      return refreshList(message);
    }
    el('total').textContent = total;
    el('paging').hidden = total <= limit;
    el('prev').disabled = offset === 0;
    el('next').disabled = offset + limit >= total;
    bookingBody.replaceChildren(...rows.map(createBookingRow));
    updateCounter();
    if (message || !rows.length) showInfo(message || 'Бронирования не найдены');
    else infoBox.hidden = true;
  } catch (error) {
    if (revision === current) showInfo(error.message, true);
  }
}

function toggleGuest() {
  el('new-guest').hidden = Boolean(el('guest_id').value);
}

async function openEditor(booking = {}) {
  clearErrors();
  const [rooms, guests] = await Promise.all([request('/rooms'), request('/guests')]);
  if (!user) return;
  el('editor-title').textContent = booking.id ? 'Бронирование №' + booking.id : 'Новое бронирование';
  el('guest_id').replaceChildren(new Option('Новый гость', ''),
    ...guests.map(g => new Option(g.name + ' · №' + g.id, g.id)));
  el('guest_id').value = booking.guest_id || '';
  el('guest_name').value = '';
  toggleGuest();
  el('room_id').replaceChildren(new Option('Выберите номер', ''),
    ...rooms.map(r => new Option(r.title + ' · ' + Number(r.nightly_rate) + ' ₽/ночь', r.id)));
  el('room_id').value = booking.room_id || '';
  el('check_in').value = booking.check_in || '';
  el('check_out').value = booking.check_out || '';
  el('status').value = booking.status || 'new';
  bookingForm.dataset.id = booking.id || '';
  editor.showModal();
}

bookingForm.onsubmit = event => {
  event.preventDefault();
  clearErrors();
  run(el('save'), async () => {
    const id = bookingForm.dataset.id;
    const data = {
      room_id: Number(el('room_id').value) || null,
      check_in: el('check_in').value || null,
      check_out: el('check_out').value || null,
      status: el('status').value
    };
    if (el('guest_id').value) data.guest_id = Number(el('guest_id').value);
    else data.guest_name = el('guest_name').value.trim();
    const row = await request(id ? '/bookings/' + id : '/bookings', id ? 'PUT' : 'POST', data);
    editor.close();
    if (!id) {
      searchInput.value = statusFilter.value = '';
      el('sort').value = '-id';
      offset = 0;
    }
    await refreshList('Бронь №' + row.id + (id ? ' изменена' : ' создана'));
  }, el('form-error'));
};

for (const [value, text] of Object.entries(STATUS_NAMES)) el('status').add(new Option(text, value));
el('guest_id').onchange = toggleGuest;
el('cancel').onclick = () => editor.close();
el('back').onclick = () => el('confirm').close();
el('create').onclick = () => run(el('create'), () => openEditor());
function firstPage() {
  offset = 0;
  refreshList();
}
el('prev').onclick = () => { offset = Math.max(0, offset - limit); refreshList(); };
el('next').onclick = () => { offset += limit; refreshList(); };
statusFilter.onchange = el('sort').onchange = firstPage;
refreshButton.onclick = () => refreshList();
searchInput.oninput = () => {
  clearTimeout(timer);
  revision++;
  timer = setTimeout(firstPage, 300);
};
if (localStorage.getItem('token')) {
  run(login.querySelector('button'), async () => openList(await request('/auth/me')), el('login-error'));
}
