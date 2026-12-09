<script setup>
import { onMounted, ref } from 'vue';
import { del, get, notify, onLogin } from '../api.js';

const items = ref(null);
const open = ref(null);
async function load() {
  try { items.value = await get('/messages'); } catch (e) { notify(e.message, 'error'); }
}
onMounted(load);
onLogin(load);

async function remove(m) {
  if (!confirm(`Nachricht von ${m.name} löschen?`)) return;
  try {
    await del(`/messages/${m.id}`);
    items.value = items.value.filter((x) => x.id !== m.id);
    notify('Nachricht gelöscht.');
  } catch (e) {
    notify(e.message, 'error');
  }
}

// Stored as UTC by SQLite.
const when = (s) => new Date(s.replace(' ', 'T') + 'Z').toLocaleString('de-DE', { dateStyle: 'short', timeStyle: 'short' });
</script>

<template>
  <div class="list-page">
    <header class="list-page__head">
      <h1>Nachrichten</h1>
      <RouterLink to="/kontakt" class="btn">Standorte</RouterLink>
    </header>
    <p class="muted">Alle Nachrichten aus dem Kontaktformular, auch wenn die E-Mail nicht zugestellt werden konnte.
      Nach 180 Tagen werden sie automatisch gelöscht.</p>
    <p v-if="!items" class="muted">Lade …</p>
    <p v-else-if="!items.length" class="card muted">Noch keine Nachrichten.</p>
    <div v-for="m in items" v-else :key="m.id" class="card message" :class="{ 'is-open': open === m.id }">
      <button type="button" class="message__head" :aria-expanded="open === m.id" @click="open = open === m.id ? null : m.id">
        <span class="message__from">{{ m.name }}</span>
        <span class="message__snippet muted">{{ m.message }}</span>
        <span v-if="!m.mail_sent" class="badge badge--warn" title="Die E-Mail konnte nicht versendet werden. Die Nachricht ist nur hier gespeichert.">nicht per E-Mail</span>
        <span class="nowrap muted">{{ when(m.created_at) }}</span>
      </button>
      <div v-if="open === m.id" class="message__body">
        <p>
          <a :href="`mailto:${m.email}`">{{ m.email }}</a>
          <template v-if="m.phone"> · <a :href="`tel:${m.phone}`">{{ m.phone }}</a></template>
        </p>
        <p class="pre-line">{{ m.message }}</p>
        <div class="edit__actions">
          <a :href="`mailto:${m.email}?subject=${encodeURIComponent('Ihre Anfrage')}`" class="btn btn--primary btn--small">Antworten</a>
          <button type="button" class="btn btn--danger btn--small" @click="remove(m)">Löschen</button>
        </div>
      </div>
    </div>
  </div>
</template>
