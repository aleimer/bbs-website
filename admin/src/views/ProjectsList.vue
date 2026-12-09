<script setup>
import { computed, ref } from 'vue';
import { useOrderedList } from '../composables.js';

const { data, items, busy, move } = useOrderedList({ endpoint: '/projects', order: '/projects-order', pick: (r) => r.items });
const query = ref('');
const shown = computed(() => {
  const q = query.value.trim().toLowerCase();
  return (items.value || []).map((p, index) => ({ ...p, index })).filter((p) => !q || p.title.toLowerCase().includes(q));
});
</script>

<template>
  <div class="list-page">
    <header class="list-page__head">
      <h1>Referenzen</h1>
      <RouterLink to="/referenzen/neu" class="btn btn--primary">+ Neue Referenz</RouterLink>
    </header>
    <p v-if="data && !data.base" class="card notice">
      Es ist noch keine Übersichtsseite gewählt, Referenzen erscheinen deshalb nicht auf der Website.
      <RouterLink to="/einstellungen">Einstellungen öffnen</RouterLink>
    </p>
    <p v-else-if="data" class="muted">
      Erscheinen in dieser Reihenfolge als Karten auf <a :href="data.base" target="_blank" rel="noopener">{{ data.base }}</a>.
    </p>
    <div class="card">
      <input v-model="query" type="search" placeholder="Referenz suchen …" class="list-search">
      <p v-if="!items" class="muted">Lade …</p>
      <table v-else class="table">
        <thead><tr><th class="thumb-col"></th><th>Titel</th><th>Status</th><th class="order-col">Reihenfolge</th></tr></thead>
        <tbody>
          <tr v-for="p in shown" :key="p.id" class="table__row" @click="$router.push(`/referenzen/${p.id}`)">
            <td><img v-if="p.image" :src="p.image" alt="" class="thumb"><span v-else class="thumb thumb--empty"></span></td>
            <td><RouterLink :to="`/referenzen/${p.id}`">{{ p.title }}</RouterLink></td>
            <td><span v-if="!p.published" class="badge">Entwurf</span><span v-else class="muted">online</span></td>
            <td class="order-col" @click.stop>
              <button type="button" class="btn btn--small btn--ghost" title="Nach oben" :disabled="busy || query || p.index === 0" @click="move(p.index, -1)">▲</button>
              <button type="button" class="btn btn--small btn--ghost" title="Nach unten" :disabled="busy || query || p.index === items.length - 1" @click="move(p.index, 1)">▼</button>
            </td>
          </tr>
          <tr v-if="!shown.length"><td colspan="4" class="muted">Keine Referenzen.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
