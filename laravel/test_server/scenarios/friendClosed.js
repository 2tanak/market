// Сценарий: получатель онлайн (чат закрыт / открыт) — полная цепочка доставки с ACK:
// 1) отправляем событие получателю в user_room_${partner_id} и ждём ACK
// 2) получив ACK (status 2 или 3), вызываем triggerLaravelStatusUpdate (/api/ping_success) и шлём обратную связь отправителю
export default async function friendClosed(ctx) {
  const {
    io,
    msgId,
    sender_id,
    partner_id,
    token,
    eventName,
    parsed,
    triggerLaravelStatusUpdate,
  } = ctx;

  const targetRoom = `user_room_${partner_id}`;
  console.log(`[SCENARIO:friend_closed] Шлём событие ${eventName} получателю в ${targetRoom} и ждём ACK...`);

  io.to(targetRoom)
    .timeout(5000)
    .emit(eventName, parsed.data, async (err, responses) => {
      if (err) {
        console.error(
          `[SCENARIO:friend_closed] Таймаут ACK от user_id=${partner_id} (${targetRoom}) для msg_id=${msgId}`,
        );
        return;
      }

      const clientResponse = responses[0];
      const statusFromClient = clientResponse?.status ?? 2;

      console.log(`[SCENARIO:friend_closed] Клиент user_id=${partner_id} вернул статус: ${statusFromClient}`);
      console.log(`[SCENARIO:friend_closed] Сообщение ${msgId} получено клиентом. Очередь не нужна.`);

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
