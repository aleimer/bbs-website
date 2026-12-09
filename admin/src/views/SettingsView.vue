<script setup>
import { computed, onMounted, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import RichEditor from '../components/RichEditor.vue';
import ImageField from '../components/ImageField.vue';
import { get, notify, notifySaved, onLogin, put } from '../api.js';
import { loadPages, pageOptions, pages } from '../stores.js';

if (!pages.loaded) loadPages();
const pageChoices = computed(() => pageOptions(pages.list).filter((o) => !o.link));

const form = ref(null);
const snapshot = ref('');
const errors = ref({});
const saving = ref(false);
const dirty = computed(() => form.value && JSON.stringify(form.value) !== snapshot.value);

async function load() {
  try {
    form.value = await get('/settings');
    snapshot.value = JSON.stringify(form.value);
  } catch (e) { notify(e.message, 'error'); }
}
onMounted(load);
onLogin(() => { if (!form.value) load(); });
onBeforeRouteLeave(() => !dirty.value || confirm('Es gibt ungespeicherte Änderungen. Trotzdem verlassen?'));

async function save() {
  saving.value = true;
  errors.value = {};
  try {
    const res = await put('/settings', form.value);
    form.value = res.item;
    snapshot.value = JSON.stringify(form.value);
    notifySaved(res);
  } catch (e) {
    errors.value = e.fields || {};
    notify(e.message, 'error');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <form v-if="form" class="edit" @submit.prevent="save">
    <header class="edit__head">
      <h1>Einstellungen</h1>
      <div class="edit__actions">
        <a href="/" target="_blank" rel="noopener" class="btn">Startseite ansehen ↗</a>
        <button class="btn btn--primary" :disabled="saving">{{ saving ? 'Speichert …' : dirty ? 'Speichern' : 'Gespeichert ✓' }}</button>
      </div>
    </header>
    <div class="edit__grid">
      <div class="edit__body card">
        <h2>Startseite</h2>
        <RichEditor v-model="form.home_intro" label="Einleitung (oben auf der Startseite)" allow-h1 :error="errors.home_intro" />
        <label class="field">
          <span>Beschreibung für Google</span>
          <textarea v-model="form.home_description" rows="3" maxlength="300"></textarea>
          <small class="hint">{{ form.home_description.length }}/160 Zeichen.</small>
        </label>
      </div>
      <aside class="edit__side">
        <div class="card">
          <ImageField v-model="form.home_image" label="Bild auf der Startseite" :error="errors.home_image" />
        </div>
        <div class="card">
          <h2 class="card__title">Referenzen &amp; Kontakt</h2>
          <label class="field">
            <span>Referenzen erscheinen auf</span>
            <select v-model="form.projects_page">
              <option value="">– keine Seite –</option>
              <option v-for="o in pageChoices" :key="o.id" :value="String(o.id)">{{ o.label }}</option>
            </select>
            <small v-if="errors.projects_page" class="error">{{ errors.projects_page }}</small>
            <small v-else class="hint">Unter dem Text dieser Seite stehen die Referenz-Karten, jede Referenz bekommt eine Adresse darunter.</small>
          </label>
          <label class="field">
            <span>Standorte &amp; Formular erscheinen auf</span>
            <select v-model="form.contact_page">
              <option value="">– keine Seite –</option>
              <option v-for="o in pageChoices" :key="o.id" :value="String(o.id)">{{ o.label }}</option>
            </select>
            <small v-if="errors.contact_page" class="error">{{ errors.contact_page }}</small>
          </label>
          <label class="field">
            <span>Formular-Nachrichten senden an</span>
            <input v-model="form.contact_email" type="email" maxlength="200" placeholder="info@…">
            <small v-if="errors.contact_email" class="error">{{ errors.contact_email }}</small>
            <small v-else class="hint">Leer = Nachrichten nur im Admin unter „Nachrichten“.</small>
          </label>
          <label class="field">
            <span>Absender der E-Mails</span>
            <input v-model="form.mail_from" type="email" maxlength="200" placeholder="noreply@bbs-international.com">
            <small v-if="errors.mail_from" class="error">{{ errors.mail_from }}</small>
            <small v-else class="hint">Muss eine Adresse der eigenen Domain sein, sonst landen die Mails im Spam.</small>
          </label>
        </div>
        <div class="card">
          <label class="field">
            <span>Name der Website *</span>
            <input v-model="form.site_name" required maxlength="80">
            <small v-if="errors.site_name" class="error">{{ errors.site_name }}</small>
            <small v-else class="hint">Erscheint im Browser-Tab hinter jedem Seitentitel.</small>
          </label>
        </div>
      </aside>
    </div>
  </form>
  <p v-else class="muted">Lade …</p>
</template>
