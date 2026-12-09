<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import RichEditor from '../components/RichEditor.vue';
import ImageField from '../components/ImageField.vue';
import { get, slugify } from '../api.js';
import { useAutoSlug, useEditForm } from '../composables.js';

const props = defineProps({ id: Number });
const router = useRouter();

const { form, errors, loadError, saving, dirty, save, remove } = useEditForm({
  id: () => props.id,
  endpoint: '/projects',
  empty: () => ({ title: '', slug: '', teaser: '', image: '', body: '', meta_description: '', published: true }),
  onSaved: (item, isNew) => { if (isNew) router.replace(`/referenzen/${item.id}`); },
  onDeleted: () => router.push('/referenzen'),
  deleteQuestion: (f) => `Referenz „${f.title}“ wirklich löschen?`,
});
const slug = useAutoSlug(form, () => !props.id, slugify);

// Address prefix = path of the overview page (from the settings).
const base = ref(null);
onMounted(async () => { try { base.value = (await get('/projects')).base; } catch { /* shown in the list */ } });
</script>

<template>
  <p v-if="loadError" class="card error">{{ loadError }}</p>
  <form v-else-if="form" class="edit" @submit.prevent="save">
    <header class="edit__head">
      <div>
        <RouterLink to="/referenzen" class="muted">← Referenzen</RouterLink>
        <h1>{{ form.title || 'Neue Referenz' }}</h1>
      </div>
      <div class="edit__actions">
        <a v-if="id && form.published && form.path" :href="form.path" target="_blank" rel="noopener" class="btn">Ansehen ↗</a>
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
            <span class="slug__prefix">{{ base || '/…/' }}</span>
            <input v-model="form.slug" maxlength="120" @input="slug.touched()">
            <span class="slug__suffix">/</span>
          </div>
          <small v-if="errors.slug" class="error">{{ errors.slug }}</small>
          <small v-else-if="id" class="hint">Wird die Adresse geändert, funktionieren alte Links auf diese Referenz nicht mehr.</small>
        </label>
        <RichEditor v-model="form.body" label="Text" :error="errors.body" />
      </div>

      <aside class="edit__side">
        <div class="card">
          <label class="field toggle">
            <input v-model="form.published" type="checkbox">
            <span>Veröffentlicht</span>
          </label>
        </div>
        <div class="card">
          <ImageField v-model="form.image" hint="Auf der Karte in der Übersicht und oben auf der Seite." :error="errors.image" />
          <label class="field">
            <span>Kurzbeschreibung</span>
            <textarea v-model="form.teaser" rows="4" maxlength="1000"></textarea>
            <small class="hint">Text auf der Karte. Leer = Anfang des Textes.</small>
          </label>
          <label class="field">
            <span>Beschreibung für Google</span>
            <textarea v-model="form.meta_description" rows="3" maxlength="300"></textarea>
            <small class="hint">Leer = Kurzbeschreibung.</small>
          </label>
        </div>
        <div v-if="id" class="card">
          <button type="button" class="btn btn--danger btn--block" @click="remove">Referenz löschen</button>
        </div>
      </aside>
    </div>
  </form>
  <p v-else class="muted">Lade …</p>
</template>
