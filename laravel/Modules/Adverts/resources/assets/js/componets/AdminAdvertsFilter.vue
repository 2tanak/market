<template>
    <div class="adverts-filter">
        <div class="adverts-filter__field">
            <label for="adverts-filter-category" class="adverts-filter__label">Категория</label>
            <select
                id="adverts-filter-category"
                v-model="selectedCategory"
                class="adverts-filter__select"
                @change="onCategoryChange"
            >
                <option value="">Все категории</option>
                <option
                    v-for="(name, id) in categories"
                    :key="id"
                    :value="String(id)"
                >
                    {{ name }}
                </option>
            </select>
        </div>

        <div class="adverts-filter__field adverts-filter__field--search">
            <label for="adverts-filter-query" class="adverts-filter__label">Поиск</label>
            <input
                id="adverts-filter-query"
                v-model="searchQuery"
                type="search"
                class="adverts-filter__input"
                placeholder="Поиск по названию или описанию..."
                @input="onQueryInput"
            >
        </div>

        <div class="adverts-filter__actions">
            <button
                v-if="hasActiveFilters"
                type="button"
                class="adverts-filter__reset"
                :disabled="isLoading"
                @click="resetFilters"
            >
                Сбросить
            </button>

            <span v-if="isLoading" class="adverts-filter__status">Загрузка...</span>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    categories: {
        type: Object,
        default: () => ({}),
    },
    initialCategory: {
        type: [String, Number],
        default: '',
    },
    initialQuery: {
        type: String,
        default: '',
    },
    actionUrl: {
        type: String,
        default: '/admin/adverts',
    },
    targetSelector: {
        type: String,
        default: '#adverts-list-container',
    },
});

const selectedCategory = ref(String(props.initialCategory ?? ''));
const searchQuery = ref(String(props.initialQuery ?? ''));
const isLoading = ref(false);

let debounceTimer = null;
let activeController = null;

const hasActiveFilters = computed(() => {
    return selectedCategory.value !== '' || searchQuery.value.trim() !== '';
});

function buildRequestUrl(customUrl = null) {
    const url = new URL(customUrl || props.actionUrl, window.location.origin);

    if (!customUrl) {
        url.searchParams.delete('page');

        if (selectedCategory.value !== '') {
            url.searchParams.set('ads_category_id', selectedCategory.value);
        } else {
            url.searchParams.delete('ads_category_id');
        }

        const trimmed = searchQuery.value.trim();
        if (trimmed !== '') {
            url.searchParams.set('q', trimmed);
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
        const http = window.axios;
        const response = await http.get(requestUrl.toString(), {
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
            console.error('Ошибка загрузки списка объявлений:', error);
        }
    } finally {
        isLoading.value = false;
    }
}

function onCategoryChange() {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    fetchList();
}

function onQueryInput() {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    debounceTimer = setTimeout(() => {
        fetchList();
    }, 300);
}

function resetFilters() {
    selectedCategory.value = '';
    searchQuery.value = '';
    onCategoryChange();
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

<style scoped>
.adverts-filter {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 14px;
    margin-bottom: 16px;
    padding: 14px 16px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}

.adverts-filter__field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 220px;
}

.adverts-filter__field--search {
    flex: 1;
    min-width: 240px;
}

.adverts-filter__label {
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    margin: 0;
}

.adverts-filter__select,
.adverts-filter__input {
    height: 38px;
    padding: 6px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
    color: #0f172a;
    background: #ffffff;
    box-sizing: border-box;
}

.adverts-filter__select:focus,
.adverts-filter__input:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
}

.adverts-filter__actions {
    display: flex;
    align-items: center;
    gap: 10px;
    height: 38px;
}

.adverts-filter__reset {
    height: 38px;
    padding: 0 14px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #f8fafc;
    color: #334155;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
}

.adverts-filter__reset:hover {
    background: #f1f5f9;
}

.adverts-filter__status {
    font-size: 13px;
    color: #64748b;
}
</style>
