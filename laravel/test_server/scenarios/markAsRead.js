// Сценарий: mark_as_read (ветка messages_read из боевого server.js)
export default async function markAsRead(ctx) {
  const { io, sender_id, eventName, parsed, trace } = ctx;

  const messages_read = parsed.data?.message?.event_type;
  if (messages_read) {
    trace(
      'NODE',
      `Событие messages_read (status=${parsed.data?.message?.status}) -> отправка уведомления отправителю в user_room_${sender_id}`,
    );
    io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
    return false;
  }
}
