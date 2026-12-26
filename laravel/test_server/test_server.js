import express from 'express';
import http from 'http';
import { Server } from 'socket.io';
import redis from 'ioredis';
import axios from 'axios';
import { initTrace } from './trace.js';
import { createHelpers } from './helpers.js';
import noAck from './scenarios/noAck.js';
import friendClosed from './scenarios/friendClosed.js';
import markAsRead from './scenarios/markAsRead.js';

const app = express();
const server = http.createServer(app);

const port = process.env.TEST_PORT || 3001;
const redisPort = process.env.REDIS_PORT || 6379;
const url = process.env.INTERNAL_API_URL || 'http://nginx';
const TEST_CHANNEL_PREFIX = 'laravel_database_test_action';

// Реестр подключаемых тестовых сценариев
const scenarios = {
  no_ack: noAck,
  friend_closed: friendClosed,
  mark_as_read: markAsRead,
};

const client = redis.createClient({
  host: 'redis',
  port: redisPort,
});

const subClient = redis.createClient({
  host: 'redis',
  port: redisPort,
});

const trace = initTrace(client, subClient);
const { triggerLaravelJob, triggerLaravelStatusUpdate } = createHelpers(trace);

app.use((req, res, next) => {
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE');
  res.setHeader(
    'Access-Control-Allow-Headers',
    'Origin, X-Requested-With, Content-Type, Accept',
  );
  next();
});

app.get('/test', (req, res) => res.send('11111111'));

const io = new Server(server, {
  cors: {
    origin: '*',
    methods: ['GET', 'POST'],
  },
});

io.use(async (socket, next) => {
  try {
    const token = socket.handshake?.auth?.token;
    const email = socket.handshake?.auth?.email;
    if (!token) {
      return next(new Error('Authentication error: No token'));
    }

    try {
      const response = await axios.post(
        `${url}/api/test/verify-token`,
        {},
        {
          headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'application/json',
          },
        },
      );

      if (response.data.success) {
        socket.verifiedUserId = response.data.user_id;
        trace(
          'SOCKET',
          `Проверка токена (POST /api/test/verify-token): успех -> user_id=${socket.verifiedUserId} (${email || response.data.email || ''})`,
        );
        return next();
      }
      trace('VALID_ERR', `Проверка токена не пройдена для ${email || 'unknown'}`);
      return next(new Error('Invalid token'));
    } catch (e) {
      console.error('[TEST_SERVER] Ошибка проверки токена (401)');
      trace('VALID_ERR', `Ошибка проверки токена (401) при подключении сокета (${email || 'unknown'})`);
      return next(new Error('Auth failed on server side'));
    }
  } catch (error) {
    console.error('[TEST_SERVER] Глобальная ошибка Middleware:', error.message);
    return next(new Error('Internal Auth Error'));
  }
});

io.on('connection', (socket) => {
  const userId = socket.verifiedUserId;
  console.log('[TEST_SERVER] Новое подключение:', userId);
  trace('SOCKET', `Пользователь user_id=${userId} ПОЯВИЛСЯ В СЕТИ (socket connected)`);

  socket.on('join', () => {
    const roomName = `user_room_${userId}`;
    socket.join(roomName);
    trace('SOCKET', `Пользователь user_id=${userId} вошёл в комнату ${roomName} и готов принимать сообщения`);
  });

  socket.on('status', (data) => {
    socket.broadcast.emit('status_update', {
      userId: socket.verifiedUserId,
      status: data,
      lastSeen: data === 'offline' ? new Date() : null,
    });
  });

  socket.on('typing', (data) => {
    const partnerId = data?.partnerId;
    if (!partnerId) return;

    socket.to(`user_room_${partnerId}`).emit('status_typing', {
      userId: socket.verifiedUserId,
      chat_id: data?.chat_id ?? null,
      status: Boolean(data.status),
    });
  });

  socket.on('disconnect', () => {
    console.log('[TEST_SERVER] Пользователь отключился:', userId);
    trace('SOCKET', `Пользователь user_id=${userId} ВЫШЕЛ ИЗ СЕТИ (disconnect)`);
    socket.broadcast.emit('status_update', {
      userId,
      status: 'offline',
      lastSeen: new Date(),
    });
  });
});

subClient.psubscribe(`${TEST_CHANNEL_PREFIX}*`, (err) => {
  if (err) {
    console.error('[TEST_SERVER] Ошибка подписки на Redis:', err.message);
    return;
  }
  console.log(`[TEST_SERVER] Слушаю Redis-канал: ${TEST_CHANNEL_PREFIX}*`);
  console.log(`[TEST_SERVER] Доступные сценарии: ${Object.keys(scenarios).join(', ')}`);
});

subClient.on('pmessage', async (pattern, channel, rawMessage) => {
  if (!channel.startsWith(TEST_CHANNEL_PREFIX)) return;

  console.log('--- [TEST_SERVER] ПОЛУЧЕНО ИЗ REDIS ---');
  console.log('Канал:', channel);

  let parsed;
  try {
    parsed = JSON.parse(rawMessage);
  } catch (e) {
    console.error('[TEST_SERVER] Невалидный JSON из Redis:', e.message);
    return;
  }

  const msg = parsed?.data?.message;
  if (!msg) {
    console.error('[TEST_SERVER] В сообщении нет data.message');
    return;
  }

  const msgId = msg.id;
  const sender_id = msg.sender_id;
  const partner_id = msg.seller_id;
  const isFromQueue = Boolean(msg.from_queue);
  if ('from_queue' in msg) {
    delete msg.from_queue;
  }

  // На клиент шлём привычное боевое имя события, чтобы SocketManager работал без правок
  const eventName = `laravel_database_action:${parsed.event}`;
  const scenarioName = msg.test_scenario || process.env.TEST_SCENARIO || 'no_ack';

  const handler = scenarios[scenarioName];
  if (!handler) {
    console.error(`[TEST_SERVER] Неизвестный сценарий: "${scenarioName}"`);
    return;
  }

  if (!isFromQueue && !msg.event_type) {
    trace(
      'NODE',
      `5) test_server.js принял событие Privates из Redis: msg_id=${msgId}, от user_id=${sender_id} для user_id=${partner_id} (сценарий=${scenarioName})`,
    );
  }

  const token = await client.get(`laravel_database_user:${sender_id}:token`);
  if (!token && !msg.event_type) {
    console.error(`[TEST_SERVER] Нет токена в Redis (laravel_database_user:${sender_id}:token) для msg_id=${msgId}`);
    if (!isFromQueue) {
      trace('VALID_ERR', `Нет токена в Redis (user:${sender_id}:token) для обратного запроса к Laravel по msg_id=${msgId}`);
    }
    return;
  }

  try {
    await handler({
      io,
      msgId,
      sender_id,
      partner_id,
      token,
      isFromQueue,
      eventName,
      parsed,
      trace,
      triggerLaravelJob,
      triggerLaravelStatusUpdate,
    });
  } catch (e) {
    console.error(`[TEST_SERVER] Ошибка выполнения сценария "${scenarioName}":`, e.message);
  }
});

server.listen(port, () => {
  console.log(`[TEST_SERVER] Socket.IO сервер запущен на порту ${port}`);
});
