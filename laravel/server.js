import express from 'express';
const app = express();
import http from 'http';


import {Server, Socket} from 'socket.io';

const port = process.env.PORT;

const redis_port = process.env.REDIS_PORT || 6379;

const url = process.env.INTERNAL_API_URL || 'http://nginx';

const message = (name, text, id) => ({name, text, id});

const server = http.createServer(app);

import redis from 'ioredis';
import axios from 'axios';
import fs from 'fs';
import path from 'path';

console.log(`Запускаюсь на порту: ${port}`);

const client = redis.createClient({
  host: 'redis',
  port: redis_port,
});
const subClient = redis.createClient({
    host: 'redis',
    port: redis_port,
});

const TRACE_CHANNEL = 'laravel_database_chat_trace';
const TRACE_ENABLED =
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
      fs.mkdirSync(dir, {recursive: true});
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
        fs.mkdirSync(dir, {recursive: true});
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

ensureTraceLogFreshForToday();
scheduleDailyTraceLogCleanup();

function trace(tag, msg, data = null) {
  if (!TRACE_ENABLED) return;
  const payload = {
    time: formatTraceTime(),
    tag,
    message: msg,
    ...(data ? {data} : {}),
  };
  writeTraceToLogFile(payload);
  client.publish(TRACE_CHANNEL, JSON.stringify(payload)).catch(() => {});
}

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
    //console.log('=== Проверка токена ===');
    const token = socket.handshake?.auth?.token;
    const email = socket.handshake?.auth?.email;

    if (!token) {
      //console.log('Доступ запрещен: Токен не прилетел');
      return next(new Error('Authentication error: No token'));
    }

    //console.log('Token принадлежит: ' + email);
    //console.log('Token: ' + token);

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
        trace(
          'SOCKET',
          `Проверка токена (POST /api/verify-token): успех -> user_id=${socket.verifiedUserId} (${email || response.data.email || ''})`,
        );

        return next();
      } else {
        console.log('Laravel вернул успех false');
        trace('VALID_ERR', `Проверка токена не пройдена для ${email || 'unknown'}`);
        return next(new Error('Invalid token'));
      }
    } catch (e) {
      console.error('Ошибка связи с Laravel или токен просрочен (401)');
      trace('VALID_ERR', `Ошибка проверки токена (401) при подключении сокета (${email || 'unknown'})`);
      return next(new Error('Auth failed on server side'));
    }
  } catch (error) {
    console.error('Глобальная ошибка Middleware:', error.message);
    return next(new Error('Internal Auth Error'));
  }
});

io.on('connection', socket => {
  const userId = socket.verifiedUserId;
  console.log('Новое подключение:', userId);
  trace('SOCKET', `Пользователь user_id=${userId} ПОЯВИЛСЯ В СЕТИ (socket connected)`);

/*
  socket.broadcast.emit('status_update', {
    userId: userId,
    status: 'online',
	join:   true
	
  });
*/
  socket.on('join', () => {
    const roomName = `user_room_${userId}`;
    if (roomName) {
      socket.join(roomName);
      trace('SOCKET', `Пользователь user_id=${userId} вошёл в комнату ${roomName} и готов принимать сообщения`);
    }
  });

/*
  socket.on('send_message', data => {
    const receiverId = data?.receiver_id || 2;
    const outgoingMessage = {
      uuid: data?.uuid || String(Date.now()),
      text: data?.text || '',
      sender_id: userId,
      receiver_id: receiverId,
      status: 1,
      created_at: data?.created_at || new Date().toISOString(),
    };

    console.log(`Принято сообщение от ${userId} для ${receiverId}:`, outgoingMessage.text);

    socket.emit('new_message', outgoingMessage);
    if (Number(receiverId) !== Number(userId)) {
      io.to(`user_room_${receiverId}`).emit('new_message', outgoingMessage);
    }
  });
  */
/*
  socket.on('status', data => {
    const userId = socket.verifiedUserId;

    console.log(`Юзер ${userId} сменил статус на: ${data}`);

    socket.broadcast.emit('status_update', {
      userId: userId,
      status: data,
      lastSeen: data === 'offline' ? new Date() : null,
    });
	
  });

  socket.on('typing', data => {
    const userId = socket.verifiedUserId;
    const receiverId = data.receiverId;

    console.log(`Юзер ${userId} сменил статус печатает на: ${data.status}`);
	console.log(data)
    socket.to(`user_room_${receiverId}`).emit('status_typing', {
      userId: userId,
      status: data.status,
    });
  });
*/
  socket.on('disconnect', () => {
    console.log('Пользователь отключился:', userId);
    trace('SOCKET', `Пользователь user_id=${userId} ВЫШЕЛ ИЗ СЕТИ (disconnect)`);

    socket.broadcast.emit('status_update', {
      userId: userId,
      status: 'offline',
      lastSeen: new Date(),
    });
	
  });
  
});

if (TRACE_ENABLED) {
  subClient.subscribe(TRACE_CHANNEL);
  subClient.on('message', function (channel, raw) {
    if (channel !== TRACE_CHANNEL) return;
    try {
      const entry = JSON.parse(raw);
      console.log(`[TRACE][${entry.time}][${entry.tag}] ${entry.message}`);
      io.emit('chat:trace', entry);
    } catch {
      // ignore malformed trace
    }
  });
}

subClient.psubscribe('laravel_database_action*');

subClient.on('pmessage', async function (pattern, channel, message) {
  if (!channel.startsWith('laravel_database_action')) return;
  //console.log('send start success1');

  console.log('--- ПОЛУЧЕНО ИЗ REDIS ---');
  console.log('Канал:', channel);
  console.log('Данные:', message);

  const parsed = JSON.parse(message);
  const eventName = channel + ':' + parsed.event;
  
  //receiverId
  const partner_id = parsed.data?.message?.seller_id;


  const sender_id = parsed.data.message.sender_id;
  const messages_read = parsed.data?.message?.event_type;
  if(messages_read){
	  //отправлем отправителю уведомление что сообщение получено
	  console.log('уведомление что сообщение прочитано статус 3');
	  trace('NODE', `Событие messages_read (status=3) -> отправка уведомления отправителю в user_room_${sender_id}`);
	  io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
	  return false;
  }
  //console.log('sender_id',sender_id);
  const msgId = parsed.data.message.id;
  const isFromQueue = Boolean(parsed.data?.message?.from_queue);
  if (parsed.data?.message && 'from_queue' in parsed.data.message) {
    delete parsed.data.message.from_queue;
  }

  if (!isFromQueue) {
    trace(
      'NODE',
      `5) server.js принял событие Privates из Redis: msg_id=${msgId}, от user_id=${sender_id} для user_id=${partner_id}`,
    );
  }

  const targetRoom = `user_room_${partner_id}`;

/*
  const senderSocket = [...io.sockets.sockets.values()].find(
    s => s.verifiedUserId === sender_id,
  );
  */
  //const token = senderSocket?.handshake?.auth?.token;
  
  const token = await client.get(`laravel_database_user:${sender_id}:token`);
  //console.log('sender_id',sender_id);
  
 // console.log('токен отправителя');
  //console.log(token);
  if (!token) {
    console.error("Нет токена для запроса к Laravel");
    if (!isFromQueue) {
      trace('VALID_ERR', `Нет токена в Redis (user:${sender_id}:token) для обратного запроса к Laravel по msg_id=${msgId}`);
    }
    return;
  }
  const clientsInRoom = io.sockets.adapter.rooms.get(targetRoom);
  if (clientsInRoom && clientsInRoom.size > 0) {
    console.log(`Юзер ${partner_id} в сети. Шлем сокет...`);
    if (!isFromQueue) {
      trace(
        'NODE',
        `Получатель user_id=${partner_id} В СЕТИ (${targetRoom}, сокетов: ${clientsInRoom.size}) -> отправляем по сокету и ждём ACK (таймаут 5 сек)...`,
      );
    }

    io.to(targetRoom)
      .timeout(5000)
      .emit(eventName, parsed.data, async (err, responses) => {
        if (err) {
          console.log(
            `Таймаут подтверждения для сообщения ${msgId}. Запускаем Job в Laravel.`,
          );
          if (!isFromQueue) {
            trace(
              'NODE',
              `6) ACK НЕ ПОЛУЧЕН за 5 сек (ветка err) для msg_id=${msgId} -> старт triggerLaravelJob()`,
            );
          }
          triggerLaravelJob(msgId, token, isFromQueue);
        } else {
			const clientResponse = responses[0];
            const statusFromClient = clientResponse?.status;
			console.log(`Клиент вернул статус: ${statusFromClient}`);
          console.log(
            `Сообщение ${msgId} получено клиентом. Очередь не нужна.`,
          );
          trace(
            'NODE',
            `6) ACK ПОЛУЧЕН от клиента user_id=${partner_id} для msg_id=${msgId}${isFromQueue ? ' (доставлено из очереди)' : ''} -> ответ: { status: ${statusFromClient} } (ветка ok)`,
            clientResponse,
          );
          triggerLaravelStatusUpdate(msgId, statusFromClient, token,sender_id,eventName,parsed);
        }
      });
  } else {
    console.log(`Юзер ${partner_id} оффлайн. Сразу запускаем Job.`);
    if (!isFromQueue) {
      trace(
        'NODE',
        `6) ACK НЕ ПОЛУЧЕН: получатель user_id=${partner_id} ОФФЛАЙН (${targetRoom} пуста) -> сразу старт triggerLaravelJob()`,
      );
    }
    triggerLaravelJob(msgId, token, isFromQueue);
  }

  if (sender_id) {
    //io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
  }
  console.log(`Событие ${eventName} отправлено от юзера с id ${sender_id}`);
  console.log(`Событие ${eventName} отправлено юзеру с id ${partner_id}`);
});

async function triggerLaravelJob(messageId, token, isFromQueue = false) {
  try {
    if (!isFromQueue) {
      trace('NODE', `Старт triggerLaravelJob(msg_id=${messageId}) -> запрос POST /api/ping`);
    }
    await axios.post(
      `${url}/api/ping`,
      {message_id: messageId},
      {
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: 'application/json',
        },
      },
    );
  } catch (e) {
    console.error('Не удалось запустить очередь в Laravel');
    trace('VALID_ERR', `Ошибка в triggerLaravelJob(msg_id=${messageId}): не удалось вызвать POST /api/ping`);
  }
}

async function triggerLaravelStatusUpdate(messageId, status, token,sender_id,eventName,parsed) {
  try {
    console.log('messageId', messageId);
    console.log('status', status);
    console.log('token', token);
    trace(
      'NODE',
      `Старт triggerLaravelStatusUpdate(msg_id=${messageId}, status=${status}) -> запрос POST /api/ping_success`,
    );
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
    console.log(`[Laravel] Статус 2 для сообщения ${messageId} подтвержден`);
	 if (sender_id) {
		 parsed.data.message.status = status;
		 console.log(`Статус ${status} для отправителя ${sender_id}`);
        io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
		console.log(`отправлена обратная связь для для отправителя ${sender_id}`);
        trace(
          'NODE',
          `Обратная связь отправлена отправителю в user_room_${sender_id}: msg_id=${messageId}, обновлённый status=${status}`,
        );
    }
	
  } catch (e) {
    console.error('Не удалось достучаться до Laravel для обновления статуса');
    trace('VALID_ERR', `Ошибка в triggerLaravelStatusUpdate(msg_id=${messageId}): не удалось вызвать POST /api/ping_success`);
  }
}

server.listen(port, () => {
  console.log('Сервер запущен на порту ' + port);
});
