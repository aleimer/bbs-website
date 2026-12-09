<script setup>
import { computed, onMounted, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import RichEditor from '../components/RichEditor.vue';
import ImageField from '../components/ImageField.vue';
import { get, notify, notifySaved, onLogin, put } from '../api.js';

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
