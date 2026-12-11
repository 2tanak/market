<template>
  <div v-if="attributes.length > 0" style="margin-top: 15px;">
    <h4><b>Dynamic Characteristics</b></h4>
    
    <div v-for="attr in attributes" :key="attr.id" style="margin-bottom: 15px;">
      <label v-if="attr.type !== 'checkbox'" :for="attr.slug"><b>{{ attr.name }}</b></label>
      
      <!-- Тип: SELECT -->
      <select v-if="attr.type === 'select'" 
              :name="`properties[${attr.slug}]`" 
              :id="attr.slug" 
              v-model="values[attr.slug]"
              class="form-control">
        <option value="">-- Выберите вариант --</option>
        <option v-for="option in attr.options" :key="option" :value="option">
          {{ option }}
        </option>
      </select>

      <!-- Тип: NUMBER / INTEGER -->
      <input v-else-if="attr.type === 'number' || attr.type === 'integer'"
             type="number"
             step="any"
             :name="`properties[${attr.slug}]`"
             :id="attr.slug"
             v-model="values[attr.slug]"
             class="form-control">

      <!-- Тип: CHECKBOX -->
      <div v-else-if="attr.type === 'checkbox'" class="checkbox">
        <label>
          <input type="checkbox" 
                 :name="`properties[${attr.slug}]`" 
                 v-model="values[attr.slug]"
                 true-value="1"
                 false-value="0">
          {{ attr.name }}
        </label>
      </div>

      <!-- Дефолтный TEXT -->
      <input v-else 
             type="text" 
             :name="`properties[${attr.slug}]`" 
             :id="attr.slug" 
             v-model="values[attr.slug]"
             class="form-control">

      <!-- ТОЧЕЧНЫЙ ВЫВОД ОШИБКИ ДЛЯ КОНКРЕТНОГО ДИНАМИЧЕСКОГО ПОЛЯ -->
      <span v-if="validationErrors[attr.slug]" class="help-block" style="display: block; margin-top: 5px;">
        <strong style="color:#a94442">{{ validationErrors[attr.slug] }}</strong>
      </span>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';

const attributes = ref([]);
const values = ref({});
// Объект для хранения ошибок валидации бэкенда
const validationErrors = ref({});
let savedProperties = {};
let activeRequestId = 0;

const setLoaderVisible = (visible) => {
  const loader = document.getElementById('dynamic-attributes-loader');
  if (loader) {
    loader.style.display = visible ? 'flex' : 'none';
  }
};

const fetchAttributes = async (categoryId) => {
  const requestId = ++activeRequestId;

  if (!categoryId) {
    setLoaderVisible(false);
    attributes.value = [];
    values.value = {};
    return;
  }

  attributes.value = [];
  setLoaderVisible(true);

  try {
    const token = window.apiToken;
    const response = await axios.get(`/api/categories/${categoryId}/attributes`, {
      headers: { 'Authorization': `Bearer ${token}` }
    });

    if (requestId !== activeRequestId) {
      return;
    }

    if (response.data?.data?.attributes) {
      attributes.value = response.data.data.attributes;
      const initialValues = {};
      attributes.value.forEach(attr => {
        if (savedProperties && savedProperties[attr.slug] !== undefined) {
          initialValues[attr.slug] = String(savedProperties[attr.slug]);
        } else {
          initialValues[attr.slug] = attr.type === 'checkbox' ? '0' : '';
        }
      });
      values.value = initialValues;
    }
  } catch (error) {
    if (requestId === activeRequestId) {
      console.error("Ошибка загрузки динамических атрибутов:", error);
    }
  } finally {
    if (requestId === activeRequestId) {
      setLoaderVisible(false);
    }
  }
};

const handleCategoryChange = (event) => {
  savedProperties = {}; 
  validationErrors.value = {}; // Сбрасываем старые ошибки при смене категории
  fetchAttributes(event.detail);
};

onMounted(() => {
  const rootEl = document.getElementById('dynamic-attributes-root');
  
  // 1. Парсим сохраненные значения
  const savedData = rootEl ? rootEl.getAttribute('data-saved') : null;
  if (savedData && savedData !== 'null') {
    try {
      savedProperties = JSON.parse(savedData);
      values.value = { ...savedProperties };
    } catch (e) { console.error(e); }
  }

  // 2. Парсим ошибки из сессии Laravel
  const rawErrors = rootEl ? rootEl.getAttribute('data-errors') : null;
  if (rawErrors && rawErrors !== '[]' && rawErrors !== 'null') {
    try {
      const parsedErrors = JSON.parse(rawErrors);
      const cleanedErrors = {};
      
      // Laravel присылает ключи вида "properties.year". Избавляемся от "properties."
      Object.keys(parsedErrors).forEach(key => {
        const cleanKey = key.replace('properties.', '');
        cleanedErrors[cleanKey] = parsedErrors[key][0]; // Берем первый текст ошибки
      });
      
      validationErrors.value = cleanedErrors;
    } catch (e) { console.error("Ошибка парсинга ошибок бэкенда:", e); }
  }

  window.addEventListener('category-changed', handleCategoryChange);

  const selector = document.getElementById('ads_category_id');
  if (selector && selector.value) {
    fetchAttributes(selector.value);
  }
});

onUnmounted(() => {
  setLoaderVisible(false);
  window.removeEventListener('category-changed', handleCategoryChange);
});
</script>
