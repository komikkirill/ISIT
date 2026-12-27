// Отдельный интеграционный тест для локального Redis ЛР10 (Windows, Node.js 20+).
const { execFileSync, spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const path = require('node:path');
const { setTimeout: wait } = require('node:timers/promises');
const dir = path.join(process.env.LOCALAPPDATA, 'HotelManage10', 'redis');
const server = path.join(dir, 'redis-server.exe');
const cli = (...args) => execFileSync(path.join(dir, 'redis-cli.exe'), ['-p', '6380', ...args],
  { windowsHide: true, encoding: 'utf8' }).trim();

function verifyInstance() {
  const cmd = '(Get-Process -Id (Get-NetTCPConnection -LocalPort 6380 -State Listen -LocalAddress 127.0.0.1).OwningProcess).Path';
  const owner = execFileSync('powershell.exe', ['-NoProfile', '-Command', cmd],
    { windowsHide: true, encoding: 'utf8' }).trim();
  assert.equal(owner.toLowerCase(), server.toLowerCase(), 'Чужой экземпляр Redis');
  assert.equal(cli('PING'), 'PONG');
}

async function test() {
  verifyInstance();
  const base = 'http://127.0.0.1:8010/api/';
  const headers = { 'Content-Type': 'application/json' };
  const created = [];
  async function send(method, url, data, expected) {
    const response = await fetch(base + url, { method, headers, body: JSON.stringify(data) });
    assert(response.ok, method + ' ' + url + ' HTTP ' + response.status);
    if (response.status === 204) return;
    const row = await response.json();
    if (method === 'POST' && url === 'bookings') created.push(row.id);
    if (expected) {
      assert.equal(response.headers.get('x-cache'), expected);
      console.log('PASS', method, '/api/' + url, 'HTTP', response.status, 'X-Cache:', expected, 'status:', row.status);
    }
    return row;
  }

  const session = await send('POST', 'auth/login', {email: 'admin@example.com', password: '123456'});
  headers.Authorization = 'Bearer ' + session.token;
  try {
    const input = {room_id: 1, guest_id: 1, check_in: '2031-02-01', check_out: '2031-02-03', status: 'done'};
    const booking = await send('POST', 'bookings', input, 'BYPASS');
    const item = 'bookings/' + booking.id;
    await send('GET', item, undefined, 'MISS');
    await send('GET', item, undefined, 'HIT');
    verifyInstance();
    // Снимок сохраняет старую карточку, чтобы проверить защиту от устаревших данных.
    cli('SHUTDOWN', 'SAVE');
    try {
      assert.equal((await send('GET', item, undefined, 'BYPASS')).status, 'done');
      await send('POST', 'bookings', {...input, room_id: 2}, 'BYPASS');
      await send('PATCH', item, {status: 'new'}, 'BYPASS');
    } finally {
      const proc = spawn(server, ['--bind','127.0.0.1','--port','6380','--save','','--appendonly','no'],
        {cwd: dir, windowsHide: true, stdio: 'ignore', detached: true});
      proc.unref();
      await wait(1800);
      verifyInstance();
      console.log('Redis: PONG');
    }
    for (const state of ['MISS', 'HIT']) {
      assert.equal((await send('GET', item, undefined, state)).status, 'new');
    }
    console.log('PASS  После перезапуска Redis получены актуальные данные');
  } finally {
    for (const id of created) await send('DELETE', 'bookings/' + id);
    await send('POST', 'auth/logout');
  }
}
test().catch(error => { console.error(error.message); process.exitCode = 1; });
