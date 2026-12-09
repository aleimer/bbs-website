<script setup>
import { onMounted, onUnmounted, ref } from 'vue';

defineProps({ title: String, wide: Boolean });
const emit = defineEmits(['close']);
const box = ref(null);

const onKey = (e) => { if (e.key === 'Escape') { e.stopPropagation(); emit('close'); } };
onMounted(() => {
  document.addEventListener('keydown', onKey, true);
  box.value?.querySelector('input, select, textarea, button')?.focus();
});
onUnmounted(() => document.removeEventListener('keydown', onKey, true));
</script>

<template>
  <Teleport to="body">
    <div class="modal-backdrop" @mousedown.self="emit('close')">
      <div ref="box" class="modal card" :class="{ 'modal--wide': wide }" role="dialog" aria-modal="true" :aria-label="title">
        <header class="modal__head">
          <h2>{{ title }}</h2>
          <button type="button" class="btn btn--ghost" aria-label="Schließen" @click="emit('close')">✕</button>
        </header>
        <div class="modal__body"><slot /></div>
        <footer v-if="$slots.footer" class="modal__foot"><slot name="footer" /></footer>
      </div>
    </div>
  </Teleport>
</template>
