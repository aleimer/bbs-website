<script setup>
import Modal from './Modal.vue';
import MediaBrowser from './MediaBrowser.vue';

defineProps({ only: String, title: { type: String, default: 'Datei wählen' } });
const emit = defineEmits(['pick', 'close']);
</script>

<template>
  <Modal :title="title" wide @close="emit('close')">
    <MediaBrowser mode="pick" :only="only" @pick="emit('pick', $event)" />
  </Modal>
</template>
