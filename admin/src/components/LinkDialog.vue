<script setup>
import { computed, onMounted, ref } from 'vue';
import Modal from './Modal.vue';
import MediaPicker from './MediaPicker.vue';
import { loadPages, pageOptions, pages } from '../stores.js';

const props = defineProps({ href: { type: String, default: '' } });
const emit = defineEmits(['apply', 'close']);

const url = ref(props.href);
const label = ref(''); // suggested link text: page title or file name
const picking = ref(false);
onMounted(() => { if (!pages.loaded) loadPages(); });

const options = computed(() => pageOptions(pages.list).filter((o) => !o.link));
const pickedPage = computed({
  get: () => options.value.find((o) => o.path === url.value)?.path ?? '',
  set: (v) => {
    if (!v) return;
    url.value = v;
    label.value = options.value.find((o) => o.path === v)?.label.trim()
      ?? { '/aktuelles/': 'Aktuelles', '/veranstaltungen/': 'Termine' }[v] ?? '';
  },
});
const valid = computed(() => /^(\/(?!\/)|#|https?:\/\/|mailto:|tel:)/i.test(url.value.trim()));

function normalize(v) {
  v = v.trim();
  if (/^[^\s@/]+@[^\s@/]+\.[a-z]{2,}$/i.test(v)) return 'mailto:' + v; // plain e-mail address
  if (/^www\./i.test(v)) return 'https://' + v;
  return v;
}
function apply() {
  url.value = normalize(url.value);
  if (valid.value) emit('apply', url.value, label.value);
}
</script>

<template>
  <Modal title="Link" @close="emit('close')">
    <form id="link-form" @submit.prevent="apply">
      <label class="field">
        <span>Seite dieser Website</span>
        <select v-model="pickedPage">
          <option value="">– Seite wählen –</option>
          <option value="/aktuelles/">Aktuelles (Übersicht)</option>
          <option value="/veranstaltungen/">Termine (Übersicht)</option>
          <option v-for="o in options" :key="o.id" :value="o.path">{{ o.label }}</option>
        </select>
      </label>
      <p class="muted center">oder</p>
      <label class="field">
        <span>Adresse</span>
        <input v-model="url" @input="label = ''" placeholder="https://… oder name@firma.de oder /kontakt/">
        <small class="hint">Externe Seite, E-Mail-Adresse, Telefon (tel:+49…) oder Pfad auf dieser Website.</small>
      </label>
      <button type="button" class="btn btn--small" @click="picking = true">Datei aus Medien verlinken …</button>
      <p v-if="url && !valid && !normalize(url).match(/^(\/|https?:|mailto:|tel:|#)/)" class="error">Bitte eine gültige Adresse eingeben.</p>
    </form>
    <template #footer>
      <button v-if="href" type="button" class="btn btn--ghost" @click="emit('apply', '')">Link entfernen</button>
      <span class="grow"></span>
      <button type="button" class="btn" @click="emit('close')">Abbrechen</button>
      <button type="submit" form="link-form" class="btn btn--primary">Übernehmen</button>
    </template>
    <MediaPicker v-if="picking" title="Datei verlinken" @close="picking = false" @pick="url = $event.url; label = $event.name; picking = false" />
  </Modal>
</template>
