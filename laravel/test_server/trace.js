import fs from 'fs';
import path from 'path';

export const TRACE_CHANNEL = 'laravel_database_chat_trace';
export const TRACE_ENABLED =
  process.env.CHAT_TRACE !== 'false' && process.env.APP_DEBUG !== 'false';

const TRACE_LOG_PATH = path.resolve(process.cwd(), 'storage/logs/chat_trace.log');

function formatDateKey(date = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function formatTraceTime() {
  const now = new Date();
  const pad = (n, len = 2) => String(n).padStart(len, '0');
  return `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}.${pad(now.getMilliseconds(), 3)}`;
}

function formatTerminalTraceLine(entry) {
  const time = entry.time || formatTraceTime();
  const tag = String(entry.tag || 'TRACE').padEnd(9, ' ');
  return `[${time}] [${tag}] ${entry.message}\n`;
}

function ensureTraceLogFreshForToday() {
  try {
    const dir = path.dirname(TRACE_LOG_PATH);
    if (!fs.existsSync(dir)) {
      fs.mkdirSync(dir, { recursive: true });
    }
    if (!fs.existsSync(TRACE_LOG_PATH)) {
      return;
    }
    const stat = fs.statSync(TRACE_LOG_PATH);
    if (stat.size > 0 && formatDateKey(stat.mtime) !== formatDateKey(new Date())) {
      fs.writeFileSync(TRACE_LOG_PATH, '', 'utf8');
    }
  } catch {
    // ignore file stat/truncate errors
  }
}

function writeTraceToLogFile(entry) {
  try {
    ensureTraceLogFreshForToday();
    fs.appendFileSync(TRACE_LOG_PATH, formatTerminalTraceLine(entry), 'utf8');
  } catch {
    // ignore file write errors
  }
}

function scheduleDailyTraceLogCleanup() {
  const now = new Date();
  const nextMidnight = new Date(
    now.getFullYear(),
    now.getMonth(),
    now.getDate() + 1,
    0,
    0,
    0,
    50,
  );
  const delayMs = Math.max(1000, nextMidnight.getTime() - now.getTime());

  const timer = setTimeout(() => {
    try {
      const dir = path.dirname(TRACE_LOG_PATH);
      if (!fs.existsSync(dir)) {
        fs.mkdirSync(dir, { recursive: true });
      }
      fs.writeFileSync(TRACE_LOG_PATH, '', 'utf8');
    } catch {
      // ignore midnight truncate errors
    }
    scheduleDailyTraceLogCleanup();
  }, delayMs);

  if (typeof timer.unref === 'function') {
    timer.unref();
  }
}

export function initTrace(client, subClient) {
  ensureTraceLogFreshForToday();
  scheduleDailyTraceLogCleanup();

  if (TRACE_ENABLED) {
    subClient.subscribe(TRACE_CHANNEL);
    subClient.on('message', function (channel, raw) {
      if (channel !== TRACE_CHANNEL) return;
      try {
        const entry = JSON.parse(raw);
        console.log(`[TRACE][${entry.time}][${entry.tag}] ${entry.message}`);
      } catch {
        // ignore malformed trace
      }
    });
  }

  return function trace(tag, msg, data = null) {
    if (!TRACE_ENABLED) return;
    const payload = {
      time: formatTraceTime(),
      tag,
      message: msg,
      ...(data ? { data } : {}),
    };
    writeTraceToLogFile(payload);
    client.publish(TRACE_CHANNEL, JSON.stringify(payload)).catch(() => {});
  };
}
