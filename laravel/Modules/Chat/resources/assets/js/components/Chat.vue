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
import axios from "axios";
import { v4 as uuidv4 } from "uuid";
import useUserStore from "@chat/stores/userStore";
import useMessagesStore from "@chat/stores/MessagesStore";
import { uniqueArray } from "@chat/utils/unigueArray";
import useOnlineStore from "@chat/stores/onlineStore.js";
import { handleActivity } from "@chat/utils/chat.js";
import { getSocket } from "@socket/socketService";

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
const text = ref("");
const isSending = ref(false);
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
const defaultListingId = 1;
//у кого открыт чат
let timer = null;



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

const startReadTimer = () => {
    if (timer) {
        clearTimeout(timer);
        timer = null;
    }

    const unread_count = Number(user_partner?.value?.unread_count || 0);
    const partnerId = user_partner?.value?.id;
    const targetChatId = user_partner?.value?.chat_id;

    if (unread_count > 0 && partnerId && targetChatId) {
        timer = setTimeout(() => {
            if (user_partner?.value?.chat_id !== targetChatId) {
                return;
            }

            const idsToUpdate = [];

            for (let i = 0; i < messages.value.length; i++) {
                const m = messages.value[i];
                if (Number(m.sender_id) === Number(partnerId)) {
                    if (Number(m.status) < 3 && m.server_id) {
                        idsToUpdate.push(m.server_id);
                    } else if (Number(m.status) === 3) {
                        break;
                    }
                }
                if (i >= 60) break;
            }

            if (idsToUpdate.length > 0) {
                axios
                    .post("/api/mark-as-read", {
                        channels: "action",
                        message_ids: idsToUpdate,
                        sender_id: partnerId,
                        status: 3,
                        chat_id: targetChatId,
                    })
                    .then((response) => {
                        console.log(
                            `Чат с ${partnerId} помечен как прочитанный ${response.data?.ids}`,
                        );
                        userStore?.resetUnread(targetChatId);
                    })
                    .catch((err) => {
                        console.error(
                            'Не удалось обновить статус "прочитано"',
                            err?.response?.data || err,
                        );
                    });
            }
        }, 600);
    }
};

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

const send = async () => {
    if (isSending.value) return;

    const text_trim = text.value.trim();
    if (!text_trim || !user_partner.value?.id) return;

    stopTyping(user_partner.value.id);

    const message = {
        uuid: uuidv4(),
        channels: "action",
        text: text_trim,
        status: 1,
        seller_id: user_partner.value.id,
        sender_id: authUser.value?.id,
        created_at: new Date().toISOString(),
        ...(user_partner.value?.chat_id
            ? { chat_id: user_partner.value.chat_id }
            : {
                  listing_id:
                      user_partner.value?.listing_id ?? defaultListingId,
              }),
    };

    messagesStore.setMessage(message);
    text.value = "";
    isSending.value = true;

    try {
        const { data } = await axios.post("/api/message", message);
        const savedMessage = data?.message;

        // Синхронизируем серверный id/chat_id у только что отправленного сообщения
        if (savedMessage) {
            messagesStore.updateMessageStatus(savedMessage);
            userStore.updateUserLastMessage(
                user_partner.value.id,
                savedMessage.last_message,
                savedMessage.chat_id,
            );
        }
		
    } catch (error) {
        console.error(
            "Ошибка отправки сообщения:",
            error?.response?.data || error,
        );
        // Откатываем оптимистичное сообщение и возвращаем текст в поле ввода
        messagesStore.setMessages(
            messages.value.filter((m) => m.uuid !== message.uuid),
        );
        text.value = text_trim;
    } finally {
        isSending.value = false;
    }
};
onMounted(() => {
    socket.value = getSocket();
    //console.log(authUser.value.id);
});
onUnmounted(() => {
    stopTyping();
    if (timer) {
        clearTimeout(timer);
        timer = null;
    }
    isOnlineStore.clearGlobalTimer();
    messagesStore.setIsOpen(null);
    console.log("Чат закрыт, таймеры очищены");
});
watch(
    () => user_partner.value?.chat_id,
    async (newChatId) => {
        stopTyping();
        if (timer) {
            clearTimeout(timer);
            timer = null;
        }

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
