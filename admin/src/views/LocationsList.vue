<script setup>
import { useOrderedList } from '../composables.js';

const { items, busy, move } = useOrderedList({ endpoint: '/locations', order: '/locations-order' });
</script>

<template>
  <div class="list-page">
    <header class="list-page__head">
      <h1>Kontakt · Standorte</h1>
      <div class="edit__actions">
        <RouterLink to="/nachrichten" class="btn">Nachrichten</RouterLink>
        <RouterLink to="/kontakt/neu" class="btn btn--primary">+ Neuer Standort</RouterLink>
      </div>
    </header>
    <p class="muted">Erscheinen in dieser Reihenfolge auf der Kontaktseite, darunter das Kontaktformular. Der erste Standort steht auch im Fußbereich jeder Seite.</p>
    <div class="card">
      <p v-if="!items" class="muted">Lade …</p>
      <table v-else class="table">
        <thead><tr><th>Name</th><th>Adresse</th><th>Telefon</th><th>Status</th><th class="order-col">Reihenfolge</th></tr></thead>
        <tbody>
          <tr v-for="(l, index) in items" :key="l.id" class="table__row" @click="$router.push(`/kontakt/${l.id}`)">
            <td><RouterLink :to="`/kontakt/${l.id}`">{{ l.name }}</RouterLink><br><small class="muted">{{ l.person }}</small></td>
            <td class="pre-line">{{ l.address }}</td>
            <td class="nowrap">{{ l.phone }}</td>
            <td><span v-if="!l.published" class="badge">Entwurf</span><span v-else class="muted">online</span></td>
            <td class="order-col" @click.stop>
              <button type="button" class="btn btn--small btn--ghost" title="Nach oben" :disabled="busy || index === 0" @click="move(index, -1)">▲</button>
              <button type="button" class="btn btn--small btn--ghost" title="Nach unten" :disabled="busy || index === items.length - 1" @click="move(index, 1)">▼</button>
            </td>
          </tr>
          <tr v-if="!items.length"><td colspan="5" class="muted">Keine Standorte.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
