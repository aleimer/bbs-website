<script setup>
import { ref } from 'vue';
import MediaPicker from './MediaPicker.vue';

const model = defineModel({ type: String, default: '' });
defineProps({ label: { type: String, default: 'Bild' }, hint: String, error: String });
const picking = ref(false);
</script>

<template>
  <div class="field">
    <span>{{ label }}</span>
    <div class="image-field">
      <img v-if="model" :src="model" alt="">
      <div class="image-field__actions">
        <button type="button" class="btn btn--small" @click="picking = true">{{ model ? 'Ändern' : 'Bild wählen' }}</button>
        <button v-if="model" type="button" class="btn btn--small btn--ghost" @click="model = ''">Entfernen</button>
      </div>
    </div>
    <small v-if="hint" class="hint">{{ hint }}</small>
    <small v-if="error" class="error">{{ error }}</small>
    <MediaPicker v-if="picking" only="image" title="Bild wählen" @close="picking = false"
                 @pick="model = $event.url; picking = false" />
  </div>
</template>
