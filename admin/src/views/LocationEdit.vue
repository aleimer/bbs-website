<script setup>
import { useRouter } from 'vue-router';
import { useEditForm } from '../composables.js';

const props = defineProps({ id: Number });
const router = useRouter();

const { form, errors, loadError, saving, dirty, save, remove } = useEditForm({
  id: () => props.id,
  endpoint: '/locations',
  empty: () => ({ name: '', person: '', address: '', phone: '', fax: '', email: '', note: '', published: true }),
  onSaved: (item, isNew) => { if (isNew) router.replace(`/kontakt/${item.id}`); },
  onDeleted: () => router.push('/kontakt'),
  deleteQuestion: (f) => `Standort „${f.name}“ wirklich löschen?`,
});
</script>

<template>
  <p v-if="loadError" class="card error">{{ loadError }}</p>
  <form v-else-if="form" class="edit" @submit.prevent="save">
    <header class="edit__head">
      <div>
        <RouterLink to="/kontakt" class="muted">← Standorte</RouterLink>
        <h1>{{ form.name || 'Neuer Standort' }}</h1>
      </div>
      <div class="edit__actions">
        <button class="btn btn--primary" :disabled="saving">
          {{ saving ? 'Speichert …' : dirty || !id ? 'Speichern' : 'Gespeichert ✓' }}
        </button>
      </div>
    </header>

    <div class="edit__grid">
      <div class="edit__body card">
        <label class="field">
          <span>Name *</span>
          <input v-model="form.name" required maxlength="200" class="input--large" placeholder="z. B. BBS Ingenieurbüro Thüringen">
          <small v-if="errors.name" class="error">{{ errors.name }}</small>
        </label>
        <label class="field">
          <span>Ansprechpartner / Leitung</span>
          <input v-model="form.person" maxlength="200">
        </label>
        <label class="field">
          <span>Adresse</span>
          <textarea v-model="form.address" rows="5" maxlength="1000" placeholder="Straße Nr.&#10;PLZ Ort"></textarea>
          <small class="hint">Zeilenumbrüche werden übernommen.</small>
        </label>
        <div class="row">
          <label class="field">
            <span>Telefon</span>
            <input v-model="form.phone" type="tel" maxlength="60">
            <small v-if="errors.phone" class="error">{{ errors.phone }}</small>
          </label>
          <label class="field">
            <span>Fax</span>
            <input v-model="form.fax" type="tel" maxlength="60">
            <small v-if="errors.fax" class="error">{{ errors.fax }}</small>
          </label>
        </div>
        <label class="field">
          <span>E-Mail</span>
          <input v-model="form.email" type="email" maxlength="200">
          <small v-if="errors.email" class="error">{{ errors.email }}</small>
        </label>
        <label class="field">
          <span>Zusatz</span>
          <textarea v-model="form.note" rows="4" maxlength="2000"></textarea>
          <small class="hint">Kleiner Text unter den Kontaktdaten, z. B. Öffnungszeiten oder Anfahrt.</small>
        </label>
      </div>

      <aside class="edit__side">
        <div class="card">
          <label class="field toggle">
            <input v-model="form.published" type="checkbox">
            <span>Veröffentlicht</span>
          </label>
        </div>
        <div v-if="id" class="card">
          <button type="button" class="btn btn--danger btn--block" @click="remove">Standort löschen</button>
        </div>
      </aside>
    </div>
  </form>
  <p v-else class="muted">Lade …</p>
</template>
