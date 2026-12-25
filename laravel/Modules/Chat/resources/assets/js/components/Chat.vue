<template>
    <div class="chat-parent" @mousedown="onlineStatus">
        <!-- Шапка -->
        <header class="chat-header">
            <div v-if="user_partner?.id" class="avatar"></div>
            <div class="user-info">
                <span class="user-name">{{ user_partner?.listing_title || user_partner?.name }}</span>
                <span
                    v-if="user_partner?.typing === true"
                    class="user-typing"
                >
                    печатает<span class="header-typing-dots"
                        ><span>.</span><span>.</span><span>.</span></span
                    >
                </span>
                <span
                    v-else-if="user_partner?.online === 'online'"
                    class="user-status"
                    >в сети</span
                >
                <span
                    v-else-if="user_partner?.online === 'offline'"
                    class="user-status"
                    >был(а) недавно</span
                >
            </div>
        </header>

        <!-- Область сообщений -->
        <main
            ref="messagesArea"
            class="messages-area chat-background"
            @scroll="onlineStatus(); handleScroll()"
        >
            <div ref="textBox" class="text-box">
                <!-- Индикатор набора текста собеседником в стиле WhatsApp (внизу чата) -->
                <Transition name="wa-typing">
                    <div
                        v-if="user_partner?.typing === true"
                        key="typing-indicator"
                        class="msg-row is-them typing-row"
                        aria-label="Собеседник печатает"
                    >
                        <div class="msg-bubble typing-bubble">
                            <div class="wa-typing-dots">
                                <span class="wa-dot"></span>
                                <span class="wa-dot"></span>
                                <span class="wa-dot"></span>
                            </div>
                        </div>
                    </div>
                </Transition>

                <div
                    v-for="msg in messages"
                    :key="msg.uuid"
                    :class="[
                        'msg-row',
                        msg.sender_id == authUser?.id ? 'is-me' : 'is-them',
                        { 'msg-appear': msg.isNew },
                    ]"
                >
                    <div class="msg-bubble">
                        <div class="msg-text">{{ msg.text }}</div>
                        <div class="msg-meta">
                            <span class="msg-time">{{
                                formatTime(msg?.created_at)
                            }}</span>

                            <span
                                v-if="msg.sender_id == authUser?.id"
                                class="msg-status"
                                :class="{ 'is-read': msg.status == 3 }"
                            >
                                {{
                                    msg.status === 1
                                        ? "✓"
                                        : msg.status >= 2
                                          ? "✓✓"
                                          : "🕒"
                                }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Лоадер подгрузки истории -->
                <div v-if="loading && loadPartition" class="top-loader-row">
                    <div class="spinner"></div>
                </div>
            </div>
        </main>

        <!-- Футер (текстовая область и кнопка отправить) -->
        <footer v-if="user_partner?.id" class="chat-footer">
            <div class="input-wrapper">
                <textarea
                    v-model="text"
                    rows="2"
                    @input="handleTyping"
                    @keydown.enter.exact.prevent="send"
                    placeholder="Введите сообщение..."
                    class="chat-textarea"
                ></textarea>
                <button
                    type="button"
                    @click="send"
                    :disabled="isSending || !text.trim()"
                    :class="[
                        'send-btn',
                        { 'is-sending': isSending, 'is-ready': !!text.trim() },
                    ]"
                    aria-label="Отправить сообщение"
                >
                    <span class="send-icon-wrap">
                        <svg
                            class="send-svg"
                            viewBox="0 0 24 24"
                            width="20"
                            height="20"
                            fill="currentColor"
                        >
                            <path
                                d="M1.101 21.757L23.8 12.028 1.101 2.3l.011 7.912 13.623 1.816-13.623 1.817-.011 7.912z"
                            ></path>
                        </svg>
                        <span class="send-spinner"></span>
                    </span>
                </button>
            </div>
        </footer>
    </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from "vue";
import useUserStore from "@chat/stores/userStore";
import useMessagesStore from "@chat/stores/MessagesStore";
import { useOnlineStatus } from "@chat/composables/useOnlineStatus";
import { useSendMessage } from "@chat/composables/useSendMessage";
import { useReadMessages } from "@chat/composables/useReadMessages";
import { useTyping } from "@chat/composables/useTyping";
import { useChatHistory } from "@chat/composables/useChatHistory";

const userStore = useUserStore();
const messagesStore = useMessagesStore();

const user_partner = computed(() => userStore?.user_partner);
const messagesArea = ref(null);
const textBox = ref(null);
const isScreenFilled = ref(false);
const authUser = ref(
    window.authUser || { id: 1, name: "admin", email: "admin@mail.ru" },
);

const { onlineStatus } = useOnlineStatus();

const formatTime = (dateStr) => {
    if (!dateStr) return "";
    const date = new Date(dateStr);
    if (Number.isNaN(date.getTime())) return "";
    return date.toLocaleTimeString("ru-RU", {
        hour: "2-digit",
        minute: "2-digit",
    });
};

// 1. Индикатор «печатает...»
const { handleTyping, stopTyping } = useTyping({ authUser });

// 2. Авто-прочтение непрочитанных сообщений
const { startReadTimer, clearReadTimer } = useReadMessages();

// 3. История сообщений и пагинация
const {
    messages,
    loading,
    loadPartition,
    fetchAndSyncMessages,
    loadMore,
    resetHistory,
} = useChatHistory();

// 4. Отправка сообщения
const { text, isSending, send } = useSendMessage({
    userPartner: user_partner,
    authUser,
    onBeforeSend: () => stopTyping(),
});

const handleScroll = () => {

  //clientHeight — видимая высота окна чата;
  //scrollHeight — полная высота всего контента сообщений внутри;
  //scrollTop — на сколько пикселей сейчас прокручено.
  
    // когда сообщений мало и они целиком помещаются на экране (скроллбара ещё нет, прокручивать нечего).
    if (!messagesArea.value || loadPartition.value) {
        return;
    }
	
    //scrollHeight меньше clientHeight, скролла нет, прокручивать нечего
    const { scrollTop, clientHeight, scrollHeight } = messagesArea.value;
    if (scrollHeight <= clientHeight) {
        return;
    }

    const currentScroll = Math.abs(scrollTop);
    const isAtTop = currentScroll + clientHeight >= scrollHeight - 10;

    if (isAtTop) {
        loadMore();
    }
};

onUnmounted(() => {
    stopTyping();
    clearReadTimer();
    messagesStore.setIsOpen(null);
    console.log("Чат закрыт, таймеры очищены");
});

watch(
    () => user_partner.value?.chat_id,
    async (newChatId) => {
        stopTyping();
        clearReadTimer();
        isScreenFilled.value = false;
        resetHistory();

        if (newChatId) {
            messagesStore.setIsOpen(newChatId);
            await fetchAndSyncMessages();
            if (user_partner.value?.chat_id === newChatId) {
                startReadTimer();
            }
        } else {
            messagesStore.setIsOpen(null);
            messagesStore.setMessages([]);
        }
    },
    { immediate: true },
);

watch(
    messages,
    async () => {
        if (
            messages.value.length === 0 ||
            isScreenFilled.value ||
            loadPartition.value
        ) {
            return;
        }

        await nextTick();

        if (!messagesArea.value || !textBox.value) {
            return;
        }

        const areaHeightWithoutScroll =
            messagesArea.value.getBoundingClientRect().height;
        const currentTextBoxHeight =
            textBox.value.getBoundingClientRect().height;

        if (currentTextBoxHeight >= areaHeightWithoutScroll) {
            isScreenFilled.value = true;
        } else {
            await loadMore();
        }
    },
    { deep: true },
);
</script>
