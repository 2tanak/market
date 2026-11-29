import Redis from 'ioredis';

const REDIS_PORT = Number(process.env.REDIS_PORT || 6379);
const CHANNEL = 'laravel_database_chat_trace';

const COLORS = {
  reset: '\x1b[0m',
  dim: '\x1b[90m',
  HTTP: '\x1b[36m',      // голубой
  VALID: '\x1b[32m',     // зелёный
  VALID_ERR: '\x1b[31m', // красный
  MYSQL: '\x1b[34m',     // синий
  NODE: '\x1b[35m',      // пурпурный
  QUEUE: '\x1b[33m',     // жёлтый
  WORKER: '\x1b[93m',    // ярко-жёлтый
  SOCKET: '\x1b[92m',    // ярко-зелёный
};

const sub = new Redis({ host: 'redis', port: REDIS_PORT });

sub.subscribe(CHANNEL, (err) => {
  if (err) {
    console.error('Ошибка подписки на канал трассировки:', err.message);
    process.exit(1);
  }
  console.log('\x1b[36m============================================================\x1b[0m');
  console.log('\x1b[1m  Живая трассировка цепочки чата запущена (Ctrl+C — выход)  \x1b[0m');
  console.log('\x1b[36m============================================================\x1b[0m\n');
});

sub.on('message', (channel, raw) => {
  if (channel !== CHANNEL) return;
  try {
    const item = JSON.parse(raw);
    const color = COLORS[item.tag] || COLORS.HTTP;
    const tag = String(item.tag || 'TRACE').padEnd(9, ' ');
    console.log(`${COLORS.dim}[${item.time || ''}]${COLORS.reset} ${color}[${tag}]${COLORS.reset} ${item.message}`);
  } catch {
    console.log(raw);
  }
});

process.on('SIGINT', async () => {
  await sub.quit();
  process.exit(0);
});
