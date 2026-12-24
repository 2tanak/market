<template>
    <div class="chat-parent" @mousedown="activity">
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
            @scroll="handleScroll"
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
import { ref, watch, computed, nextTick, toRaw, onMounted, onUnmounted } from "vue";
import useUserStore from "@chat/stores/userStore";
import useMessagesStore from "@chat/stores/MessagesStore";
import { uniqueArray } from "@chat/utils/unigueArray";
import useOnlineStore from "@chat/stores/onlineStore.js";
import { handleActivity } from "@chat/utils/chat.js";
import { getSocket } from "@socket/socketService";
import { useSendMessage } from "@chat/composables/useSendMessage";
import { useReadMessages } from "@chat/composables/useReadMessages";

// Stores
const userStore = useUserStore();
const messagesStore = useMessagesStore();
const isOnlineStore = useOnlineStore();



// Computed
const user_partner = computed(() => userStore?.user_partner);
const messages = computed(() => messagesStore?.selectedMessages || []);
const hasMore = computed(() => Boolean(messagesStore?.hasMore));
const loading = computed(() => Boolean(messagesStore?.loading));

// Refs & state
const isScreenFilled = ref(false);
const loadPartition = ref(false);
const messagesArea = ref(null);
const textBox = ref(null);
const socket = ref(null);
//typing
const isTyping = ref(false); // Печатает ли текущий пользователь
let typingTimeout = null; // Таймер для сброса статуса «печатает»
let typingPartnerId = null; // ID собеседника, которому отправлен статус typing: true
let typingChatId = null; // chat_id, в который отправлен статус typing: true

// объявление переменных
let currentPage = 1;



// функции
const activity = () => {
    handleActivity(socket.value || getSocket(), isOnlineStore);
};

const authUser = ref(
    window.authUser || { id: 1, name: "admin", email: "admin@mail.ru" },
);



const formatTime = (dateStr) => {
    if (!dateStr) return "";
    const date = new Date(dateStr);
    if (Number.isNaN(date.getTime())) return "";
    return date.toLocaleTimeString("ru-RU", {
        hour: "2-digit",
        minute: "2-digit",
    });
};


const stopTyping = (partnerIdOverride = null, chatIdOverride = null) => {
    if (typingTimeout) {
        clearTimeout(typingTimeout);
        typingTimeout = null;
    }

    const targetPartnerId =
        partnerIdOverride ?? typingPartnerId ?? user_partner.value?.id;
    const targetChatId =
        chatIdOverride ?? typingChatId ?? user_partner.value?.chat_id ?? null;

    if (isTyping.value && targetPartnerId) {
        const activeSocket = socket.value || getSocket();
        if (activeSocket) {
            activeSocket.emit("typing", {
                userId: authUser.value?.id,
                partnerId: targetPartnerId,
                chat_id: targetChatId,
                status: false,
            });
        }
    }

    isTyping.value = false;
    typingPartnerId = null;
    typingChatId = null;
};

const handleTyping = () => {
    const activeSocket = socket.value || getSocket();
    const partnerId = user_partner.value?.id;
    const chatId = user_partner.value?.chat_id ?? null;
    if (!activeSocket || !partnerId || !authUser.value?.id) return;

    if (!isTyping.value) {
        isTyping.value = true;
        typingPartnerId = partnerId;
        typingChatId = chatId;
        activeSocket.emit("typing", {
            userId: authUser.value.id,
            partnerId,
            chat_id: chatId,
            status: true,
        });
    }

    if (typingTimeout) clearTimeout(typingTimeout);

    typingTimeout = setTimeout(() => {
        stopTyping(partnerId, chatId);
    }, 2000);
};

const { startReadTimer, clearReadTimer } = useReadMessages();

const handleScroll = () => {
    activity();

    if (!messagesArea.value || !hasMore.value || loadPartition.value) {
        return;
    }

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

const loadMore = async () => {
    if (!hasMore.value) {
        return;
    }

    const chat_id = user_partner.value?.chat_id;
    if (!chat_id || loadPartition.value || messages.value.length === 0) {
        return;
    }

    const lastTime = messages.value[messages.value.length - 1]?.created_at;
    if (!lastTime) {
        return;
    }

    loadPartition.value = true;

    try {
        const response = await messagesStore.fetchMessages({
            chat_id,
            created_at: lastTime,
            newm: 0,
        });

        // Защита от гонки при переключении чата во время запроса
        if (user_partner.value?.chat_id !== chat_id) {
            return;
        }

        const incoming = Array.isArray(response?.data) ? response.data : [];
        const plainMessages = toRaw(messages.value).map((m) => toRaw(m));

        uniqueArray(incoming, plainMessages, (merged) => {
            messagesStore.setMessages(merged);
        });
    } catch (error) {
        console.error(
            "Ошибка догрузки истории сообщений:",
            error?.response?.data || error,
        );
    } finally {
        loadPartition.value = false;
    }
};

const fetchAndSyncMessages = async () => {
    const chat_id = user_partner.value?.chat_id;
    if (!chat_id) {
        messagesStore.setMessages([]);
        return;
    }

    currentPage = 1;

    try {
        const res = await messagesStore.fetchMessages({
            chat_id,
            created_at: 0,
            newm: 1,
            page: currentPage,
        });

        if (user_partner.value?.chat_id !== chat_id) {
            return;
        }

        const data = Array.isArray(res?.data) ? res.data : [];
        messagesStore.setMessages(data);
    } catch (error) {
        console.error(
            "Ошибка первичной загрузки сообщений:",
            error?.response?.data || error,
        );
        if (user_partner.value?.chat_id === chat_id) {
            messagesStore.setMessages([]);
        }
    }
};

const { text, isSending, send } = useSendMessage({
    userPartner: user_partner,
    authUser,
    onBeforeSend: () => stopTyping(user_partner.value?.id, user_partner.value?.chat_id),
});
onMounted(() => {
    socket.value = getSocket();
    //console.log(authUser.value.id);
});
onUnmounted(() => {
    stopTyping();
    clearReadTimer();
    isOnlineStore.clearGlobalTimer();
    messagesStore.setIsOpen(null);
    console.log("Чат закрыт, таймеры очищены");
});
watch(
    () => user_partner.value?.chat_id,
    async (newChatId) => {
        stopTyping();
        clearReadTimer();

        isScreenFilled.value = false;
        loadPartition.value = false;
        currentPage = 1;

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
            !hasMore.value ||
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
