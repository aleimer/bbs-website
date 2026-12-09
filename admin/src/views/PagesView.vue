<script setup>
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageTree from '../components/PageTree.vue';
import { notify, notifySaved, onLogin, put } from '../api.js';
import { loadPages, pages } from '../stores.js';

const route = useRoute();
const router = useRouter();
const currentId = computed(() => (route.params.id ? Number(route.params.id) : null));

onMounted(loadPages);
onLogin(loadPages);

async function move(items, movedId) {
  const before = pages.list.find((p) => p.id === movedId)?.path;
  try {
    const res = await put('/pages-order', { items });
    pages.list = res.item;
    const after = pages.list.find((p) => p.id === movedId)?.path;
    notifySaved(res, before !== after ? `Verschoben – neue Adresse ${after}` : 'Reihenfolge gespeichert');
  } catch (e) {
    notify(e.message, 'error');
    loadPages();
  }
}
</script>

<template>
  <div class="split">
    <section class="split__side card">
      <header class="split__head">
        <h1>Seiten &amp; Menü</h1>
        <button type="button" class="btn btn--primary btn--small" @click="router.push('/seiten/neu')">+ Neue Seite</button>
      </header>
      <p v-if="!pages.loaded" class="muted">Lade …</p>
      <PageTree v-else :pages="pages.list" :current-id="currentId" @move="move" />
    </section>
    <section class="split__main">
      <RouterView :key="route.fullPath" />
    </section>
  </div>
</template>
