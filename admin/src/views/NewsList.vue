<script setup>
import { computed, onMounted, ref } from 'vue';
import { formatDate, get, notify, onLogin } from '../api.js';

const items = ref(null);
const query = ref('');
async function load() {
  try { items.value = await get('/news'); } catch (e) { notify(e.message, 'error'); }
}
onMounted(load);
onLogin(load);
const shown = computed(() => {
  const q = query.value.trim().toLowerCase();
  return (items.value || []).filter((n) => !q || n.title.toLowerCase().includes(q));
});
</script>

<template>
  <div class="list-page">
    <header class="list-page__head">
      <h1>Aktuelles</h1>
      <RouterLink to="/aktuelles/neu" class="btn btn--primary">+ Neue Meldung</RouterLink>
    </header>
    <div class="card">
      <input v-model="query" type="search" placeholder="Meldung suchen …" class="list-search">
      <p v-if="!items" class="muted">Lade …</p>
      <table v-else class="table">
        <thead><tr><th>Datum</th><th>Titel</th><th>Status</th></tr></thead>
        <tbody>
          <tr v-for="n in shown" :key="n.id" class="table__row" @click="$router.push(`/aktuelles/${n.id}`)">
            <td class="nowrap">{{ formatDate(n.date) }}</td>
            <td><RouterLink :to="`/aktuelles/${n.id}`">{{ n.title }}</RouterLink></td>
            <td><span v-if="!n.published" class="badge">Entwurf</span><span v-else class="muted">online</span></td>
          </tr>
          <tr v-if="!shown.length"><td colspan="3" class="muted">Keine Meldungen.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
