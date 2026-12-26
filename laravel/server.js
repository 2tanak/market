import express from 'express';
const app = express();
import http from 'http';
import { Server } from 'socket.io';
import redis from 'ioredis';
import axios from 'axios';

const port = process.env.PORT;
const redis_port = process.env.REDIS_PORT || 6379;
const url = process.env.INTERNAL_API_URL || 'http://nginx';

const server = http.createServer(app);

console.log(`Запускаюсь на порту: ${port}`);

const client = redis.createClient({
  host: 'redis',
  port: redis_port,
});
const subClient = redis.createClient({
  host: 'redis',
  port: redis_port,
});

app.use((req, res, next) => {
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE');
  res.setHeader(
    'Access-Control-Allow-Headers',
    'Origin, X-Requested-With, Content-Type, Accept',
  );
  next();
});

app.get('/test', function (req, res) {
  console.log(req.params);
  return res.send('11111111');
});

const io = new Server(server, {
  cors: {
    origin: '*',
    methods: ['GET', 'POST'],
  },
});

io.use(async (socket, next) => {
  try {
    const token = socket.handshake?.auth?.token;

    if (!token) {
      return next(new Error('Authentication error: No token'));
    }

    try {
      const response = await axios.post(
        `${url}/api/verify-token`,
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
        return next();
      } else {
        console.log('Laravel вернул успех false');
        return next(new Error('Invalid token'));
      }
    } catch (e) {
      console.error('Ошибка связи с Laravel или токен просрочен (401)');
      return next(new Error('Auth failed on server side'));
    }
  } catch (error) {
    console.error('Глобальная ошибка Middleware:', error.message);
    return next(new Error('Internal Auth Error'));
  }
});

io.on('connection', (socket) => {
  const userId = socket.verifiedUserId;
  console.log('Новое подключение:', userId);

  socket.on('join', () => {
    const roomName = `user_room_${userId}`;
    if (roomName) {
      socket.join(roomName);
    }
  });

  socket.on('status', (data) => {
    const userId = socket.verifiedUserId;
    console.log(`Юзер ${userId} сменил статус на: ${data}`);

    socket.broadcast.emit('status_update', {
      userId: userId,
      status: data,
      lastSeen: data === 'offline' ? new Date() : null,
    });
  });

  socket.on('typing', (data) => {
    const userId = socket.verifiedUserId;
    const partnerId = data?.partnerId;
    if (!partnerId) return;

    console.log(`Юзер ${userId} сменил статус печатает на: ${data.status}`);
    socket.to(`user_room_${partnerId}`).emit('status_typing', {
      userId: userId,
      chat_id: data?.chat_id ?? null,
      status: Boolean(data.status),
    });
  });

  socket.on('disconnect', () => {
    console.log('Пользователь отключился:', userId);

    socket.broadcast.emit('status_update', {
      userId: userId,
      status: 'offline',
      lastSeen: new Date(),
    });
  });
});

subClient.psubscribe('laravel_database_action*');

subClient.on('pmessage', async function (pattern, channel, message) {
  if (!channel.startsWith('laravel_database_action')) return;

  console.log('--- ПОЛУЧЕНО ИЗ REDIS ---');
  console.log('Канал:', channel);
  console.log('Данные:', message);

  const parsed = JSON.parse(message);
  const eventName = channel + ':' + parsed.event;

  const partner_id = parsed.data?.message?.seller_id;
  const sender_id = parsed.data.message.sender_id;
  const messages_read = parsed.data?.message?.event_type;
  if (messages_read) {
    console.log('уведомление что сообщение прочитано статус 3');
    io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
    return false;
  }

  const msgId = parsed.data.message.id;
  if (parsed.data?.message && 'from_queue' in parsed.data.message) {
    delete parsed.data.message.from_queue;
  }

  const targetRoom = `user_room_${partner_id}`;
  const token = await client.get(`laravel_database_user:${sender_id}:token`);

  if (!token) {
    console.error('Нет токена для запроса к Laravel');
    return;
  }

  const clientsInRoom = io.sockets.adapter.rooms.get(targetRoom);
  if (clientsInRoom && clientsInRoom.size > 0) {
    console.log(`Юзер ${partner_id} в сети. Шлем сокет...`);

    io.to(targetRoom)
      .timeout(5000)
      .emit(eventName, parsed.data, async (err, responses) => {
        if (err) {
          console.log(
            `Таймаут подтверждения для сообщения ${msgId}. Запускаем Job в Laravel.`,
          );
          triggerLaravelJob(msgId, token);
        } else {
          const clientResponse = responses[0];
          const statusFromClient = clientResponse?.status;
          console.log(`Клиент вернул статус: ${statusFromClient}`);
          console.log(
            `Сообщение ${msgId} получено клиентом. Очередь не нужна.`,
          );
          triggerLaravelStatusUpdate(
            msgId,
            statusFromClient,
            token,
            sender_id,
            eventName,
            parsed,
          );
        }
      });
  } else {
    console.log(`Юзер ${partner_id} оффлайн. Сразу запускаем Job.`);
    triggerLaravelJob(msgId, token);
  }

  console.log(`Событие ${eventName} отправлено от юзера с id ${sender_id}`);
  console.log(`Событие ${eventName} отправлено юзеру с id ${partner_id}`);
});

async function triggerLaravelJob(messageId, token) {
  try {
    await axios.post(
      `${url}/api/ping`,
      { message_id: messageId },
      {
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: 'application/json',
        },
      },
    );
  } catch (e) {
    console.error('Не удалось запустить очередь в Laravel');
  }
}

async function triggerLaravelStatusUpdate(
  messageId,
  status,
  token,
  sender_id,
  eventName,
  parsed,
) {
  try {
    console.log('messageId', messageId);
    console.log('status', status);
    console.log('token', token);
    await axios.post(
      `${url}/api/ping_success`,
      {
        message_id: messageId,
        status: status,
      },
      {
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: 'application/json',
        },
      },
    );
    console.log(`[Laravel] Статус ${status} для сообщения ${messageId} подтвержден`);
    if (sender_id) {
      parsed.data.message.status = status;
      console.log(`Статус ${status} для отправителя ${sender_id}`);
      io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
      console.log(`отправлена обратная связь для отправителя ${sender_id}`);
    }
  } catch (e) {
    console.error('Не удалось достучаться до Laravel для обновления статуса');
  }
}

server.listen(port, () => {
  console.log('Сервер запущен на порту ' + port);
});
