<template>
    <div class="admin-rooms-builder">
        <div class="builder-header">
            <h3>Типы размещения и комнаты</h3>
            <button type="button" class="btn-add-type" @click="addPropertyType">
                + Добавить тип
            </button>
        </div>

        <div v-if="!items.length" class="empty-state">
            Типы размещения ещё не добавлены. Нажмите «+ Добавить тип».
        </div>

        <div
            v-for="(item, typeIndex) in items"
            :key="typeIndex"
            class="type-card"
        >
            <input
                v-if="item.id"
                type="hidden"
                :name="`property_types[${typeIndex}][id]`"
                :value="item.id"
            />
            <input
                type="hidden"
                :name="`property_types[${typeIndex}][name]`"
                :value="item.name"
            />

            <!-- Строка самого типа -->
            <div class="type-row">
                <div class="field">
                    <label>Тип (напр. Дом)</label>
                    <select
                        v-model="item.room_type_id"
                        :name="`property_types[${typeIndex}][room_type_id]`"
                        @change="onRoomTypeChange(item)"
                    >
                        <option value="">Выберите тип</option>
                        <option
                            v-for="roomType in roomTypes"
                            :key="roomType.id"
                            :value="roomType.id"
                        >
                            {{ roomType.name }}
                        </option>
                    </select>
                </div>

                <div class="field field-sm">
                    <label>Кол-во</label>
                    <input
                        v-model.number="item.num"
                        type="number"
                        min="0"
                        :name="`property_types[${typeIndex}][num]`"
                    />
                </div>

                <div class="field field-sm">
                    <label>Человек</label>
                    <input
                        v-model.number="item.persons"
                        type="number"
                        min="1"
                        :name="`property_types[${typeIndex}][persons]`"
                    />
                </div>

                <div class="field field-md">
                    <label>Цена</label>
                    <input
                        v-model.number="item.price"
                        type="number"
                        min="0"
                        :name="`property_types[${typeIndex}][price]`"
                    />
                </div>

                <div class="row-actions">
                    <button type="button" @click="addRoom(typeIndex)">+ Комната</button>
                    <button type="button" @click="duplicatePropertyType(typeIndex)">Копия</button>
                    <button type="button" class="danger" @click="removePropertyType(typeIndex)">
                        Удалить
                    </button>
                </div>
            </div>

            <!-- Вложенные комнаты внутри выбранного типа -->
            <div v-if="item.rooms.length" class="rooms-list">
                <div
                    v-for="(room, roomIndex) in item.rooms"
                    :key="roomIndex"
                    class="room-row"
                >
                    <input
                        v-if="room.id"
                        type="hidden"
                        :name="`property_types[${typeIndex}][rooms][${roomIndex}][id]`"
                        :value="room.id"
                    />

                    <div class="field">
                        <label>Комната (напр. Спальня 1)</label>
                        <input
                            v-model="room.name"
                            type="text"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][name]`"
                        />
                    </div>

                    <div class="field field-sm">
                        <label>Кол-во</label>
                        <input
                            v-model.number="room.num"
                            type="number"
                            min="1"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][num]`"
                        />
                    </div>

                    <div class="field field-sm">
                        <label>Мест</label>
                        <input
                            v-model.number="room.persons"
                            type="number"
                            min="1"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][persons]`"
                        />
                    </div>

                    <div class="field field-md">
                        <label>Цена</label>
                        <input
                            v-model.number="room.price"
                            type="number"
                            min="0"
                            :name="`property_types[${typeIndex}][rooms][${roomIndex}][price]`"
                        />
                    </div>

                    <div class="row-actions">
                        <button type="button" @click="duplicateRoom(typeIndex, roomIndex)">
                            Копия
                        </button>
                        <button
                            type="button"
                            class="danger"
                            @click="removeRoom(typeIndex, roomIndex)"
                        >
                            Удалить
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    roomTypes: {
        type: Array,
        default: () => [],
    },
});

const items = ref(props.modelValue);

const onRoomTypeChange = (item) => {
    const matched = props.roomTypes.find((rt) => rt.id === Number(item.room_type_id));
    item.name = matched ? matched.name : '';
};

const addPropertyType = () => {
    items.value.push({
        id: null,
        room_type_id: '',
        name: '',
        num: 1,
        persons: 1,
        price: 0,
        rooms: [],
    });
};

const duplicatePropertyType = (typeIndex) => {
    const item = items.value[typeIndex];
    items.value.splice(typeIndex + 1, 0, {
        ...item,
        id: null,
        rooms: item.rooms.map((room) => ({ ...room, id: null })),
    });
};

const removePropertyType = (typeIndex) => {
    items.value.splice(typeIndex, 1);
};

const addRoom = (typeIndex) => {
    items.value[typeIndex].rooms.push({
        id: null,
        name: '',
        description: '',
        num: 1,
        persons: 1,
        price: 0,
    });
};

const duplicateRoom = (typeIndex, roomIndex) => {
    const room = items.value[typeIndex].rooms[roomIndex];
    items.value[typeIndex].rooms.splice(roomIndex + 1, 0, { ...room, id: null });
};

const removeRoom = (typeIndex, roomIndex) => {
    items.value[typeIndex].rooms.splice(roomIndex, 1);
};
</script>
