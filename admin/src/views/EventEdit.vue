<script setup>
import { useRouter } from 'vue-router';
import RichEditor from '../components/RichEditor.vue';
import { today } from '../api.js';
import { useEditForm } from '../composables.js';

const props = defineProps({ id: Number });
const router = useRouter();

const { form, errors, loadError, saving, dirty, save, remove } = useEditForm({
  id: () => props.id,
  endpoint: '/events',
  empty: () => ({ title: '', date_start: today(), date_end: '', location: '', url: '', description: '', published: true }),
  onSaved: (item, isNew) => { if (isNew) router.replace(`/termine/${item.id}`); },
  onDeleted: () => router.push('/termine'),
  deleteQuestion: (f) => `Termin „${f.title}“ wirklich löschen?`,
});
</script>

<template>
  <p v-if="loadError" class="card error">{{ loadError }}</p>
  <form v-else-if="form" class="edit" @submit.prevent="save">
    <header class="edit__head">
      <div>
        <RouterLink to="/termine" class="muted">← Termine</RouterLink>
        <h1>{{ form.title || 'Neuer Termin' }}</h1>
      </div>
      <div class="edit__actions">
        <a v-if="id && form.published" href="/veranstaltungen/" target="_blank" rel="noopener" class="btn">Ansehen ↗</a>
        <button class="btn btn--primary" :disabled="saving">
          {{ saving ? 'Speichert …' : dirty || !id ? 'Speichern' : 'Gespeichert ✓' }}
        </button>
      </div>
    </header>

    <div class="edit__grid">
      <div class="edit__body card">
        <label class="field">
          <span>Titel *</span>
          <input v-model="form.title" required maxlength="200" class="input--large">
          <small v-if="errors.title" class="error">{{ errors.title }}</small>
        </label>
        <div class="row">
          <label class="field">
            <span>Beginn *</span>
            <input v-model="form.date_start" type="date" required>
            <small v-if="errors.date_start" class="error">{{ errors.date_start }}</small>
          </label>
          <label class="field">
            <span>Ende</span>
            <input v-model="form.date_end" type="date" :min="form.date_start">
            <small v-if="errors.date_end" class="error">{{ errors.date_end }}</small>
            <small v-else class="hint">Nur bei mehrtägigen Terminen.</small>
          </label>
        </div>
        <label class="field">
          <span>Ort</span>
          <input v-model="form.location" maxlength="200" placeholder="z. B. Messe München, Halle A2">
        </label>
        <label class="field">
          <span>Link</span>
          <input v-model="form.url" placeholder="https://…">
          <small v-if="errors.url" class="error">{{ errors.url }}</small>
          <small v-else class="hint">Optional: Veranstaltungsseite oder Anmeldung.</small>
        </label>
        <RichEditor v-model="form.description" label="Beschreibung" minimal :error="errors.description" />
      </div>
      <aside class="edit__side">
        <div class="card">
          <label class="field toggle">
            <input v-model="form.published" type="checkbox">
            <span>Veröffentlicht</span>
          </label>
        </div>
        <div v-if="id" class="card">
          <button type="button" class="btn btn--danger btn--block" @click="remove">Termin löschen</button>
        </div>
      </aside>
    </div>
  </form>
  <p v-else class="muted">Lade …</p>
</template>
