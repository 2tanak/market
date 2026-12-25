// Сценарий: получатель не прислал ACK — без условий и ожидания сразу запускаем очередь (/api/ping)
// и отправляем отправителю сокет-событие со статусом, который пришёл с клиента
export default async function noAck(ctx) {
  const { io, msgId, sender_id, partner_id, token, isFromQueue, eventName, parsed, triggerLaravelJob } = ctx;

  console.log(
    `[SCENARIO:no_ack] Юзер ${partner_id} не прислал ACK для msg_id=${msgId}. Без условий запускаем очередь в Laravel.`,
  );

  await triggerLaravelJob(msgId, token, isFromQueue);

  if (sender_id) {
    const statusFromClient = parsed.data.message.status;
    parsed.data.message.status = statusFromClient;
    io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
    console.log(
      `[SCENARIO:no_ack] Отправлено событие ${eventName} (status=${statusFromClient}) отправителю в user_room_${sender_id}`,
    );
  }
}
