<script setup>
import { computed, onMounted, ref } from 'vue';
import { formatDate, get, notify, onLogin, today } from '../api.js';

const items = ref(null);
async function load() {
  try { items.value = await get('/events'); } catch (e) { notify(e.message, 'error'); }
}
onMounted(load);
onLogin(load);
const isPast = (e) => (e.date_end || e.date_start) < today();
const upcoming = computed(() => (items.value || []).filter((e) => !isPast(e)).reverse());
const past = computed(() => (items.value || []).filter(isPast));
</script>

<template>
  <div class="list-page">
    <header class="list-page__head">
      <h1>Termine</h1>
      <RouterLink to="/termine/neu" class="btn btn--primary">+ Neuer Termin</RouterLink>
    </header>
    <p v-if="!items" class="muted">Lade …</p>
    <template v-else>
      <div v-for="[title, list] in [['Kommende Termine', upcoming], ['Vergangene Termine', past]]" :key="title" class="card">
        <h2>{{ title }}</h2>
        <table class="table">
          <thead><tr><th>Datum</th><th>Titel</th><th>Ort</th><th>Status</th></tr></thead>
          <tbody>
            <tr v-for="e in list" :key="e.id" class="table__row" @click="$router.push(`/termine/${e.id}`)">
              <td class="nowrap">{{ formatDate(e.date_start) }}<template v-if="e.date_end"> – {{ formatDate(e.date_end) }}</template></td>
              <td><RouterLink :to="`/termine/${e.id}`">{{ e.title }}</RouterLink></td>
              <td>{{ e.location }}</td>
              <td><span v-if="!e.published" class="badge">Entwurf</span><span v-else class="muted">online</span></td>
            </tr>
            <tr v-if="!list.length"><td colspan="4" class="muted">Keine.</td></tr>
          </tbody>
        </table>
      </div>
      <p class="hint">Vergangene Termine verschwinden automatisch aus „Kommende Termine“ auf der Website (nächtliche Aktualisierung).</p>
    </template>
  </div>
</template>
