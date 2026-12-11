<template>
    <div class="admin-features-entry">
        <div class="admin-rooms-links">
            <a href="#" class="admin-rooms-link" @click.prevent="openSelectorModal">
                + Удобства и оснащение
            </a>

            <a
                v-if="selectedIds.length"
                href="#"
                class="admin-rooms-link admin-rooms-link--saved"
                @click.prevent="isSavedModalOpen = true"
            >
                Сохранённые удобства ({{ selectedIds.length }})
            </a>
        </div>

        <!-- Скрытые поля для отправки выбранных удобств вместе с основной формой -->
        <input
            v-for="id in selectedIds"
            :key="id"
            type="hidden"
            name="features[]"
            :value="id"
        />

        <!-- Модалка выбора удобств и оснащения -->
        <div
            v-if="isSelectorOpen"
            class="admin-rooms-modal-overlay"
            @click.self="isSelectorOpen = false"
        >
            <div class="admin-rooms-modal">
                <div class="admin-rooms-builder">
                    <div class="builder-header">
                        <h3>Удобства и оснащение</h3>
                        <button type="button" class="btn-close-modal" @click="isSelectorOpen = false">×</button>
                    </div>

                    <div
                        v-for="cat in categories"
                        :key="cat.id"
                        class="adverts-features__card"
                    >
                        <div class="adverts-features__title">{{ cat.name }}</div>
                        <div class="adverts-features__list">
                            <label
                                v-for="feat in cat.features"
                                :key="feat.id"
                                class="adverts-features__item"
                            >
                                <input
                                    v-model="draftIds"
                                    type="checkbox"
                                    :value="feat.id"
                                />
                                <span>{{ feat.name }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-cancel" @click="isSelectorOpen = false">Отмена</button>
                        <button type="button" class="btn-add-type" @click="saveSelection">Сохранить</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Модалка сохранённых удобств -->
        <div
            v-if="isSavedModalOpen"
            class="admin-rooms-modal-overlay"
            @click.self="isSavedModalOpen = false"
        >
            <div class="admin-rooms-modal">
                <div class="admin-rooms-builder">
                    <div class="builder-header">
                        <h3>Сохранённые удобства ({{ selectedIds.length }})</h3>
                        <button type="button" class="btn-close-modal" @click="isSavedModalOpen = false">×</button>
                    </div>

                    <div v-if="!selectedFeatures.length" class="empty-state">
                        Удобства не выбраны.
                    </div>

                    <div
                        v-for="feat in selectedFeatures"
                        :key="feat.id"
                        class="saved-type-row"
                    >
                        <div class="saved-type-info">
                            <strong>{{ feat.name }}</strong>
                            <small>{{ feat.categoryName }}</small>
                        </div>
                        <div class="row-actions">
                            <button type="button" class="danger" @click="removeFeature(feat.id)">
                                Удалить
                            </button>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-add-type" @click="openSelectorFromSaved">
                            Изменить выбор
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
    selected: {
        type: Array,
        default: () => [],
    },
});

const selectedIds = ref(props.selected.map(Number));
const draftIds = ref([]);
const isSelectorOpen = ref(false);
const isSavedModalOpen = ref(false);

const selectedFeatures = computed(() => {
    const list = [];
    for (const cat of props.categories) {
        for (const feat of cat.features) {
            if (selectedIds.value.includes(Number(feat.id))) {
                list.push({ id: feat.id, name: feat.name, categoryName: cat.name });
            }
        }
    }
    return list;
});

const openSelectorModal = () => {
    draftIds.value = [...selectedIds.value];
    isSelectorOpen.value = true;
};

const openSelectorFromSaved = () => {
    isSavedModalOpen.value = false;
    openSelectorModal();
};

const saveSelection = () => {
    selectedIds.value = [...draftIds.value];
    isSelectorOpen.value = false;
};

const removeFeature = (id) => {
    selectedIds.value = selectedIds.value.filter((item) => item !== Number(id));
};
</script>
