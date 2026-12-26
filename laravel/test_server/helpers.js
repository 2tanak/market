import axios from 'axios';

const url = process.env.INTERNAL_API_URL || 'http://nginx';

export function createHelpers(trace) {
  async function triggerLaravelJob(messageId, token, isFromQueue = false) {
    try {
      if (!isFromQueue) {
        trace('NODE', `Старт triggerLaravelJob(msg_id=${messageId}) -> запрос POST /api/test/ping`);
      }
      const response = await axios.post(
        `${url}/api/test/ping`,
        { message_id: messageId },
        {
          headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'application/json',
          },
        },
      );
      console.log(`[TEST_SERVER] POST /api/test/ping успех (HTTP ${response.status}) для msg_id=${messageId}`);
      return response.data;
    } catch (e) {
      console.error(`[TEST_SERVER] Ошибка POST /api/test/ping для msg_id=${messageId}:`, e.response?.status || e.message);
      trace('VALID_ERR', `Ошибка в triggerLaravelJob(msg_id=${messageId}): не удалось вызвать POST /api/test/ping`);
      throw e;
    }
  }

  async function triggerLaravelStatusUpdate(
    messageId,
    status,
    token,
    sender_id,
    eventName,
    parsed,
    io,
  ) {
    try {
      trace(
        'NODE',
        `Старт triggerLaravelStatusUpdate(msg_id=${messageId}, status=${status}) -> запрос POST /api/test/ping_success`,
      );
      const response = await axios.post(
        `${url}/api/test/ping_success`,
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
      console.log(`[TEST_SERVER] POST /api/test/ping_success успех (HTTP ${response.status}) для msg_id=${messageId}, status=${status}`);

      if (sender_id && io) {
        parsed.data.message.status = status;
        io.to(`user_room_${sender_id}`).emit(eventName, parsed.data);
        trace(
          'NODE',
          `Обратная связь отправлена отправителю в user_room_${sender_id}: msg_id=${messageId}, обновлённый status=${status}`,
        );
      }

      return response.data;
    } catch (e) {
      console.error(`[TEST_SERVER] Ошибка POST /api/test/ping_success для msg_id=${messageId}:`, e.response?.status || e.message);
      trace('VALID_ERR', `Ошибка в triggerLaravelStatusUpdate(msg_id=${messageId}): не удалось вызвать POST /api/test/ping_success`);
      throw e;
    }
  }

  return { triggerLaravelJob, triggerLaravelStatusUpdate };
}
