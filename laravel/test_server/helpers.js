import axios from 'axios';

const url = process.env.INTERNAL_API_URL || 'http://nginx';

export async function triggerLaravelJob(messageId, token, isFromQueue = false) {
  try {
    console.log(`[TEST_SERVER] triggerLaravelJob(msg_id=${messageId}, isFromQueue=${isFromQueue}) -> POST /api/ping`);
    const response = await axios.post(
      `${url}/api/ping`,
      { message_id: messageId },
      {
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: 'application/json',
        },
      },
    );
    console.log(`[TEST_SERVER] POST /api/ping успех (HTTP ${response.status}) для msg_id=${messageId}`);
    return response.data;
  } catch (e) {
    console.error(`[TEST_SERVER] Ошибка POST /api/ping для msg_id=${messageId}:`, e.response?.status || e.message);
    throw e;
  }
}

export async function triggerLaravelStatusUpdate(
  messageId,
  status,
  token,
  sender_id,
  eventName,
  parsed,
  io,
) {
  try {
    console.log(`[TEST_SERVER] triggerLaravelStatusUpdate(msg_id=${messageId}, status=${status}) -> POST /api/ping_success`);
    const response = await axios.post(
      `${url}/api/ping_success`,
      {
        message_id: messageId,
        status,
      },
      {
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: 'application/json',
        },
      },
    );
    console.log(`[TEST_SERVER] POST /api/ping_success успех (HTTP ${response.status}) для msg_id=${messageId}, status=${status}`);

    if (sender_id && io) {
      parsed.data.message.status = status;
      io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
      console.log(
        `[TEST_SERVER] Обратная связь отправлена отправителю в user_room_${sender_id}: msg_id=${messageId}, status=${status}`,
      );
    }

    return response.data;
  } catch (e) {
    console.error(`[TEST_SERVER] Ошибка POST /api/ping_success для msg_id=${messageId}:`, e.response?.status || e.message);
    throw e;
  }
}
