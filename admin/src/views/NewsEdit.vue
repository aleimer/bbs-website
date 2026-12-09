<script setup>
import { useRouter } from 'vue-router';
import RichEditor from '../components/RichEditor.vue';
import ImageField from '../components/ImageField.vue';
import { slugify, today } from '../api.js';
import { useAutoSlug, useEditForm } from '../composables.js';

const props = defineProps({ id: Number });
const router = useRouter();

const { form, errors, loadError, saving, dirty, save, remove } = useEditForm({
  id: () => props.id,
  endpoint: '/news',
  empty: () => ({ title: '', slug: '', date: today(), teaser: '', image: '', body: '', published: true }),
  onSaved: (item, isNew) => { if (isNew) router.replace(`/aktuelles/${item.id}`); },
  onDeleted: () => router.push('/aktuelles'),
  deleteQuestion: (f) => `Meldung „${f.title}“ wirklich löschen?`,
});
const slug = useAutoSlug(form, () => !props.id, slugify);
</script>

<template>
  <p v-if="loadError" class="card error">{{ loadError }}</p>
  <form v-else-if="form" class="edit" @submit.prevent="save">
    <header class="edit__head">
      <div>
        <RouterLink to="/aktuelles" class="muted">← Aktuelles</RouterLink>
        <h1>{{ form.title || 'Neue Meldung' }}</h1>
      </div>
      <div class="edit__actions">
        <a v-if="id && form.published" :href="form.path" target="_blank" rel="noopener" class="btn">Ansehen ↗</a>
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
        <label class="field">
          <span>Adresse</span>
          <div class="slug">
            <span class="slug__prefix">/aktuelles/</span>
            <input v-model="form.slug" maxlength="120" @input="slug.touched()">
            <span class="slug__suffix">/</span>
          </div>
          <small v-if="errors.slug" class="error">{{ errors.slug }}</small>
        </label>
        <RichEditor v-model="form.body" label="Text" :error="errors.body" />
      </div>

      <aside class="edit__side">
        <div class="card">
          <label class="field toggle">
            <input v-model="form.published" type="checkbox">
            <span>Veröffentlicht</span>
          </label>
          <label class="field">
            <span>Datum *</span>
            <input v-model="form.date" type="date" required>
            <small v-if="errors.date" class="error">{{ errors.date }}</small>
            <small v-else class="hint">Bestimmt die Reihenfolge (neueste zuerst).</small>
          </label>
        </div>
        <div class="card">
          <ImageField v-model="form.image" hint="Auf der Übersicht und über dem Text." :error="errors.image" />
          <label class="field">
            <span>Kurzbeschreibung</span>
            <textarea v-model="form.teaser" rows="4" maxlength="1000"></textarea>
            <small class="hint">Für die Übersicht und Google. Leer = Anfang des Textes.</small>
          </label>
        </div>
        <div v-if="id" class="card">
          <button type="button" class="btn btn--danger btn--block" @click="remove">Meldung löschen</button>
        </div>
      </aside>
    </div>
  </form>
  <p v-else class="muted">Lade …</p>
</template>
