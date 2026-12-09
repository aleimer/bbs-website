<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import RichEditor from '../components/RichEditor.vue';
import ImageField from '../components/ImageField.vue';
import { slugify } from '../api.js';
import { useAutoSlug, useEditForm } from '../composables.js';
import { loadPages, pageOptions, pages } from '../stores.js';

const props = defineProps({ id: Number, parent: Number });
const router = useRouter();

const { form, errors, loadError, saving, dirty, save, remove } = useEditForm({
  id: () => props.id,
  endpoint: '/pages',
  empty: () => ({
    parent_id: props.parent ?? null, title: '', slug: '', menu_title: '', menu: 'main', link_url: '',
    teaser: '', body: '', image: '', meta_description: '', published: true,
  }),
  onSaved: (item, isNew) => {
    loadPages();
    if (isNew) router.replace(`/seiten/${item.id}`);
  },
  onDeleted: () => { loadPages(); router.push('/seiten'); },
  deleteQuestion: (f) => `Seite „${f.title}“ wirklich löschen? Sie verschwindet sofort von der Website.`,
});
const slug = useAutoSlug(form, () => !props.id, slugify);

// Taken from the tree (not the form), so it is right even after the page was moved by drag & drop.
const current = computed(() => pages.list.find((p) => p.id === props.id));
const parentPath = computed(() => {
  const pid = props.id ? current.value?.parent_id : form.value?.parent_id;
  return pid ? (pages.list.find((p) => p.id === pid)?.path ?? '/') : '/';
});
const url = computed(() => (props.id ? current.value?.path ?? form.value?.path : null));
const children = computed(() => pages.list.filter((p) => p.parent_id === props.id));
const parentOptions = computed(() => pageOptions(pages.list).filter((o) => !o.link));
const isLink = computed({
  get: () => form.value?.link_url !== '' || form.value?._link === true,
  set: (v) => { form.value._link = v; if (!v) form.value.link_url = ''; },
});
const metaLen = computed(() => form.value?.meta_description.length ?? 0);
</script>

<template>
  <p v-if="loadError" class="card error">{{ loadError }}</p>
  <form v-else-if="form" class="edit" @submit.prevent="save">
    <header class="edit__head">
      <div>
        <p class="muted">{{ id ? 'Seite bearbeiten' : 'Neue Seite' }}</p>
        <h1>{{ form.title || 'Ohne Titel' }}</h1>
      </div>
      <div class="edit__actions">
        <a v-if="url && form.published && !form.link_url" :href="url" target="_blank" rel="noopener" class="btn">Ansehen ↗</a>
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
            <span class="slug__prefix" :title="parentPath">{{ parentPath }}</span>
            <input v-model="form.slug" maxlength="120" @input="slug.touched()">
            <span class="slug__suffix">/</span>
          </div>
          <small v-if="errors.slug" class="error">{{ errors.slug }}</small>
          <small v-else-if="id" class="hint">Wird die Adresse geändert, funktionieren alte Links auf diese Seite nicht mehr.</small>
        </label>

        <label class="field toggle">
          <input v-model="isLink" type="checkbox">
          <span>Nur Menüeintrag mit Link (keine eigene Seite)</span>
        </label>
        <label v-if="isLink" class="field">
          <span>Link-Ziel</span>
          <input v-model="form.link_url" placeholder="/aktuelles/ oder https://…">
          <small v-if="errors.link_url" class="error">{{ errors.link_url }}</small>
        </label>

        <RichEditor v-if="!isLink" v-model="form.body" label="Inhalt" :error="errors.body" />
        <p v-if="current?.listing === 'projects'" class="listing-hint">
          Unter diesem Text erscheinen automatisch die <RouterLink to="/referenzen">Referenzen</RouterLink> als Karten.
        </p>
        <p v-else-if="current?.listing === 'contact'" class="listing-hint">
          Unter diesem Text erscheinen automatisch die <RouterLink to="/kontakt">Standorte</RouterLink> und das Kontaktformular.
        </p>
      </div>

      <aside class="edit__side">
        <div class="card">
          <label class="field toggle">
            <input v-model="form.published" type="checkbox">
            <span>Veröffentlicht</span>
          </label>
          <small v-if="!form.published" class="hint">Entwurf: nicht online, auch alle Unterseiten nicht.</small>

          <label v-if="!id" class="field">
            <span>Übergeordnete Seite</span>
            <select v-model="form.parent_id">
              <option :value="null">– oberste Ebene –</option>
              <option v-for="o in parentOptions" :key="o.id" :value="o.id">{{ o.label }}</option>
            </select>
            <small v-if="errors.parent_id" class="error">{{ errors.parent_id }}</small>
          </label>

          <label class="field">
            <span>Menü</span>
            <select v-model="form.menu">
              <option value="main">Hauptmenü</option>
              <option value="footer">Fußzeile (Impressum, Datenschutz …)</option>
              <option value="none">Nicht im Menü (verborgen)</option>
            </select>
          </label>

          <label class="field">
            <span>Kurzer Menütitel</span>
            <input v-model="form.menu_title" maxlength="80" :placeholder="form.title">
            <small class="hint">Optional, falls der Titel für das Menü zu lang ist.</small>
          </label>
        </div>

        <div v-if="!isLink" class="card">
          <ImageField v-model="form.image" label="Titelbild" hint="Oben auf der Seite und auf Übersichtskarten." :error="errors.image" />
          <label class="field">
            <span>Kurzbeschreibung</span>
            <textarea v-model="form.teaser" rows="3" maxlength="1000"></textarea>
            <small class="hint">Für Übersichtskarten (z. B. auf der Startseite).</small>
          </label>
          <label class="field">
            <span>Beschreibung für Google</span>
            <textarea v-model="form.meta_description" rows="3" maxlength="300"></textarea>
            <small class="hint" :class="{ error: metaLen > 160 }">{{ metaLen }}/160 Zeichen. Leer = Anfang des Inhalts.</small>
          </label>
        </div>

        <div v-if="id" class="card">
          <RouterLink :to="`/seiten/neu?parent=${id}`" class="btn btn--block">+ Unterseite anlegen</RouterLink>
          <button type="button" class="btn btn--danger btn--block" :disabled="children.length > 0 || !!current?.listing"
                  :title="children.length ? 'Zuerst die Unterseiten löschen oder verschieben' : ''" @click="remove">
            Seite löschen
          </button>
          <small v-if="children.length" class="hint">Hat {{ children.length }} Unterseite(n) – kann nicht gelöscht werden.</small>
          <small v-else-if="current?.listing" class="hint">Wird in den Einstellungen für Referenzen bzw. Kontakt verwendet – kann nicht gelöscht werden.</small>
        </div>
      </aside>
    </div>
  </form>
  <p v-else class="muted">Lade …</p>
</template>
