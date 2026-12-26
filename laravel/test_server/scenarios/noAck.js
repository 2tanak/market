// Сценарий: получатель не прислал ACK — без условий и ожидания сразу запускаем очередь (/api/test/ping)
// и отправляем отправителю сокет-событие со статусом, который пришёл с клиента
export default async function noAck(ctx) {
  const { io, msgId, sender_id, partner_id, token, isFromQueue, eventName, parsed, trace, triggerLaravelJob } = ctx;

  if (!isFromQueue) {
    trace('NODE', `6) [no_ack] ACK НЕ ПОЛУЧЕН от user_id=${partner_id} для msg_id=${msgId} -> старт triggerLaravelJob()`);
  }

  await triggerLaravelJob(msgId, token, isFromQueue);

  if (sender_id) {
    const statusFromClient = parsed.data.message.status;
    parsed.data.message.status = statusFromClient;
    io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
    trace(
      'NODE',
      `[no_ack] Отправлено событие ${eventName} (status=${statusFromClient}) отправителю в user_room_${sender_id}`,
    );
  }
}
