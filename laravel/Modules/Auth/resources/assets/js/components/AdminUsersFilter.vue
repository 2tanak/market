<template>
    <div class="users-filter">
        <div class="users-filter__field users-filter__field--id">
            <label for="users-filter-id" class="users-filter__label">{{ labels.id }}</label>
            <input
                id="users-filter-id"
                v-model="userId"
                type="search"
                inputmode="numeric"
                class="users-filter__input"
                :placeholder="labels.id_placeholder"
                @input="onInput"
            >
        </div>

        <div class="users-filter__field users-filter__field--search">
            <label for="users-filter-query" class="users-filter__label">{{ labels.search }}</label>
            <input
                id="users-filter-query"
                v-model="searchQuery"
                type="search"
                class="users-filter__input"
                :placeholder="labels.search_placeholder"
                @input="onInput"
            >
        </div>

        <div class="users-filter__actions">
            <button
                v-if="hasActiveFilters"
                type="button"
                class="users-filter__reset"
                :disabled="isLoading"
                @click="resetFilters"
            >
                {{ labels.reset }}
            </button>

            <span v-if="isLoading" class="users-filter__status">{{ labels.loading }}</span>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    initialId: {
        type: String,
        default: '',
    },
    initialQuery: {
        type: String,
        default: '',
    },
    actionUrl: {
        type: String,
        default: '/user',
    },
    targetSelector: {
        type: String,
        default: '#users-list-container',
    },
    labels: {
        type: Object,
        default: () => ({
            id: 'ID',
            id_placeholder: 'ID пользователя',
            search: 'Поиск по имени',
            search_placeholder: 'Введите имя или ID...',
            reset: 'Сбросить',
            loading: 'Загрузка...',
        }),
    },
});

const userId = ref(props.initialId);
const searchQuery = ref(props.initialQuery);
const isLoading = ref(false);

let debounceTimer = null;
let activeController = null;

const hasActiveFilters = computed(() => {
    return userId.value.trim() !== '' || searchQuery.value.trim() !== '';
});

function buildRequestUrl(customUrl = null) {
    const url = new URL(customUrl || props.actionUrl, window.location.origin);

    if (!customUrl) {
        url.searchParams.delete('page');

        const trimmedId = userId.value.trim();
        if (trimmedId !== '') {
            url.searchParams.set('id', trimmedId);
        } else {
            url.searchParams.delete('id');
        }

        const trimmedQuery = searchQuery.value.trim();
        if (trimmedQuery !== '') {
            url.searchParams.set('q', trimmedQuery);
        } else {
            url.searchParams.delete('q');
        }
    }

    return url;
}

async function fetchList(customUrl = null) {
    if (activeController) {
        activeController.abort();
    }
    activeController = new AbortController();

    const target = document.querySelector(props.targetSelector);
    if (!target) {
        return;
    }

    const requestUrl = buildRequestUrl(customUrl);
    isLoading.value = true;

    try {
        const response = await window.axios.get(requestUrl.toString(), {
            signal: activeController.signal,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html',
            },
        });

        const parser = new DOMParser();
        const doc = parser.parseFromString(response.data, 'text/html');
        const updatedBlock = doc.querySelector(props.targetSelector);

        if (updatedBlock) {
            target.innerHTML = updatedBlock.innerHTML;
            window.history.replaceState({}, '', requestUrl.pathname + requestUrl.search);
        }
    } catch (error) {
        if (error?.code !== 'ERR_CANCELED' && error?.name !== 'CanceledError') {
            console.error('Ошибка загрузки списка пользователей:', error);
        }
    } finally {
        isLoading.value = false;
    }
}

function onInput() {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    debounceTimer = setTimeout(() => {
        fetchList();
    }, 300);
}

function resetFilters() {
    userId.value = '';
    searchQuery.value = '';
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    fetchList();
}

function handlePaginationClick(event) {
    const link = event.target.closest('.pagination-wrapper a[href]');
    if (!link) {
        return;
    }
    event.preventDefault();
    fetchList(link.href);
}

onMounted(() => {
    const target = document.querySelector(props.targetSelector);
    if (target) {
        target.addEventListener('click', handlePaginationClick);
    }
});

onBeforeUnmount(() => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    if (activeController) {
        activeController.abort();
    }
    const target = document.querySelector(props.targetSelector);
    if (target) {
        target.removeEventListener('click', handlePaginationClick);
    }
});
</script>
