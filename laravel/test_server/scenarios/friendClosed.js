// Сценарий: получатель онлайн (чат закрыт / открыт) — полная цепочка доставки с ACK:
// 1) отправляем событие получателю в user_room_${partner_id} и ждём ACK
// 2) получив ACK (status 2 или 3), вызываем triggerLaravelStatusUpdate (/api/test/ping_success) и шлём обратную связь отправителю
export default async function friendClosed(ctx) {
  const {
    io,
    msgId,
    sender_id,
    partner_id,
    token,
    isFromQueue,
    eventName,
    parsed,
    trace,
    triggerLaravelStatusUpdate,
  } = ctx;

  const targetRoom = `user_room_${partner_id}`;
  trace('NODE', `[friend_closed] Шлём событие ${eventName} получателю в ${targetRoom} и ждём ACK (таймаут 5 сек)...`);

  io.to(targetRoom)
    .timeout(5000)
    .emit(eventName, parsed.data, async (err, responses) => {
      if (err) {
        trace('NODE', `6) [friend_closed] Таймаут ACK от user_id=${partner_id} (${targetRoom}) для msg_id=${msgId}`);
        return;
      }

      const clientResponse = responses[0];
      const statusFromClient = clientResponse?.status ?? 2;

      trace(
        'NODE',
        `6) ACK ПОЛУЧЕН от клиента user_id=${partner_id} для msg_id=${msgId}${isFromQueue ? ' (доставлено из очереди)' : ''} -> ответ: { status: ${statusFromClient} } (ветка ok)`,
        clientResponse,
      );

      try {
        await triggerLaravelStatusUpdate(
          msgId,
          statusFromClient,
          token,
          sender_id,
          eventName,
          parsed,
          io,
        );
      } catch (e) {
        console.error(`[SCENARIO:friend_closed] Ошибка triggerLaravelStatusUpdate для msg_id=${msgId}:`, e.message);
      }
    });
}
