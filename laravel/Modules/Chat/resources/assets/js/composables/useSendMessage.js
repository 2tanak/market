import { ref } from 'vue';
import axios from 'axios';
import { v4 as uuidv4 } from 'uuid';
import useMessagesStore from '@chat/stores/MessagesStore';
import useUserStore from '@chat/stores/userStore';
import { sendMessageFlow } from '../core/flows/sendFlow.js';

export function useSendMessage({
  userPartner,
  authUser,
  onBeforeSend,
  defaultListingId = 1,
}) {
  const messagesStore = useMessagesStore();
  const userStore = useUserStore();
  const text = ref('');
  const isSending = ref(false);

  const send = async () => {
    if (isSending.value) return;

    const partner = userPartner.value;
    await sendMessageFlow({
      rawText: text.value,
      senderId: authUser.value?.id,
      sellerId: partner?.id,
      chatId: partner?.chat_id ?? null,
      listingId: partner?.listing_id ?? defaultListingId,
	  channels:'action',
      createUuid: uuidv4,
      http: axios,
      onBeforeSend,
      onOptimistic: (message) => {
        messagesStore.setMessage(message);
        text.value = '';
        isSending.value = true;
      },
      onSuccess: ({ savedMessage, normalizedMessage, resolvedChatId }) => {
        messagesStore.updateMessageStatus(normalizedMessage);
        userStore.updateUserLastMessage(
          partner.id,
          savedMessage.last_message,
          resolvedChatId,
        );
      },
      onError: ({ message, textTrim }) => {
        messagesStore.setMessages(
          (messagesStore.selectedMessages || []).filter((m) => m.uuid !== message.uuid),
        );
        text.value = textTrim;
      },
      onFinally: () => {
        isSending.value = false;
      },
    });
  };

  return { text, isSending, send };
}
