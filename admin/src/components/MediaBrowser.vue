<script setup>
import { computed, onMounted, ref } from 'vue';
import { api, del, formatSize, get, notify, onLogin } from '../api.js';

/**
 * Media library. mode 'manage': select a file to see details / delete it.
 * mode 'pick': clicking a file emits 'pick'. only='image' shows images only.
 */
const props = defineProps({ mode: { type: String, default: 'manage' }, only: String });
const emit = defineEmits(['pick']);

const files = ref([]);
const loading = ref(true);
const query = ref('');
const type = ref(props.only === 'image' ? 'image' : 'all');
const selected = ref(null);
const usage = ref(null);
const uploading = ref([]);
const dragging = ref(false);
const limit = ref(120);

onMounted(load);
onLogin(load);
async function load() {
  loading.value = true;
  try { files.value = await get('/media'); } catch (e) { notify(e.message, 'error'); }
  loading.value = false;
}

const shown = computed(() => {
  const q = query.value.trim().toLowerCase();
  return files.value.filter((f) =>
    (type.value === 'all' || (type.value === 'image') === f.image) &&
    (!q || f.url.toLowerCase().includes(q)));
});

async function upload(fileList) {
  for (const file of fileList) {
    const item = { name: file.name, error: '' };
    uploading.value.push(item);
    const fd = new FormData();
    fd.append('file', file);
    try {
      const saved = await api('POST', '/media', fd);
      files.value.unshift(saved);
      uploading.value.splice(uploading.value.indexOf(item), 1);
      if (props.mode === 'pick' && fileList.length === 1) emit('pick', saved);
      else select(saved);
    } catch (e) {
      item.error = e.message;
    }
  }
}
function onDrop(e) {
  dragging.value = false;
  if (e.dataTransfer?.files?.length) upload([...e.dataTransfer.files]);
}

async function select(f) {
  if (props.mode === 'pick') { emit('pick', f); return; }
  selected.value = f;
  usage.value = null;
  try { usage.value = await get('/media/usage?url=' + encodeURIComponent(f.url)); } catch { usage.value = []; }
}

async function remove() {
  const f = selected.value;
  const used = usage.value?.length ? `\n\nACHTUNG – die Datei wird noch verwendet:\n• ${usage.value.join('\n• ')}` : '';
  if (!confirm(`„${f.name}“ endgültig löschen?${used}`)) return;
  try {
    await del('/media?url=' + encodeURIComponent(f.url));
    files.value = files.value.filter((x) => x.url !== f.url);
    selected.value = null;
    notify('Datei gelöscht.');
  } catch (e) { notify(e.message, 'error'); }
}

async function copy(text) {
  try { await navigator.clipboard.writeText(text); notify('Adresse kopiert.'); } catch { /* ignore */ }
}
const icon = (f) => f.name.split('.').pop().toUpperCase();
</script>

<template>
  <div class="media" :class="{ 'media--pick': mode === 'pick' }">
    <div class="media__main">
      <label class="dropzone" :class="{ 'is-over': dragging }"
             @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="onDrop">
        <input type="file" multiple :accept="only === 'image' ? 'image/*' : undefined"
               @change="upload([...$event.target.files]); $event.target.value = ''">
        <strong>Dateien hochladen</strong> – hierher ziehen oder klicken.
        <small>Bilder werden automatisch verkleinert (max. 2400 px). PDF, Office, ZIP bis 50 MB.</small>
      </label>
      <ul v-if="uploading.length" class="uploads">
        <li v-for="u in uploading" :key="u.name" :class="{ error: u.error }">
          {{ u.name }}: {{ u.error || 'wird hochgeladen …' }}
          <button v-if="u.error" type="button" class="btn btn--ghost btn--small" @click="uploading.splice(uploading.indexOf(u), 1)">OK</button>
        </li>
      </ul>

      <div class="toolbar">
        <input v-model="query" type="search" placeholder="Dateiname suchen …" class="grow">
        <select v-if="!only" v-model="type">
          <option value="all">Alle Dateien</option>
          <option value="image">Bilder</option>
          <option value="doc">Dokumente</option>
        </select>
        <span class="muted">{{ shown.length }} Dateien</span>
      </div>

      <p v-if="loading" class="muted">Lade …</p>
      <div v-else class="media__grid">
        <button v-for="f in shown.slice(0, limit)" :key="f.url" type="button" class="media__item"
                :class="{ 'is-selected': selected?.url === f.url }" :title="f.url" @click="select(f)">
          <img v-if="f.image" :src="f.url" alt="" loading="lazy">
          <span v-else class="media__icon">{{ icon(f) }}</span>
          <span class="media__name">{{ f.name }}</span>
        </button>
      </div>
      <button v-if="shown.length > limit" type="button" class="btn" @click="limit += 120">Mehr anzeigen</button>
    </div>

    <aside v-if="mode === 'manage' && selected" class="media__detail card">
      <img v-if="selected.image" :src="selected.url" alt="">
      <h3>{{ selected.name }}</h3>
      <p class="muted">{{ formatSize(selected.size) }} · {{ new Date(selected.modified * 1000).toLocaleDateString('de-DE') }}</p>
      <div class="copy">
        <input :value="selected.url" readonly @focus="$event.target.select()">
        <button type="button" class="btn btn--small" @click="copy(selected.url)">Kopieren</button>
      </div>
      <p><a :href="selected.url" target="_blank" rel="noopener">Öffnen ↗</a></p>
      <h4>Verwendet in</h4>
      <p v-if="usage === null" class="muted">Prüfe …</p>
      <p v-else-if="!usage.length" class="muted">Nirgends (kann gelöscht werden).</p>
      <ul v-else class="usage"><li v-for="u in usage" :key="u">{{ u }}</li></ul>
      <button type="button" class="btn btn--danger" @click="remove">Datei löschen</button>
    </aside>
  </div>
</template>
