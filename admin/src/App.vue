<script setup>
import { onMounted, ref } from 'vue';
import { auth, checkSession, post, toasts, notify } from './api.js';
import LoginForm from './components/LoginForm.vue';

onMounted(checkSession);

const nav = [
  { to: '/seiten', label: 'Seiten & Menü' },
  { to: '/aktuelles', label: 'Aktuelles' },
  { to: '/referenzen', label: 'Referenzen' },
  { to: '/kontakt', label: 'Kontakt' },
  { to: '/nachrichten', label: 'Nachrichten' },
  { to: '/medien', label: 'Medien' },
  { to: '/einstellungen', label: 'Einstellungen' },
];

const rebuilding = ref(false);
async function rebuild() {
  rebuilding.value = true;
  try {
    const r = await post('/rebuild');
    notify(`Website neu erzeugt: ${r.rebuild.files} Dateien.`);
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    rebuilding.value = false;
  }
}

async function logout() {
  try { await post('/logout'); } catch { /* ignore */ }
  auth.user = null;
  auth.csrf = '';
}
</script>

<template>
  <div v-if="!auth.checked" class="boot">Lade …</div>

  <template v-else>
    <div class="shell" :inert="!auth.user || undefined">
      <aside class="sidebar">
        <div class="brand">
          <img src="/logo.svg" alt="" width="32" height="32">
          <span>BBS Admin</span>
        </div>
        <nav>
          <RouterLink v-for="n in nav" :key="n.to" :to="n.to" class="sidebar__link">{{ n.label }}</RouterLink>
        </nav>
        <div class="sidebar__foot">
          <a href="/" target="_blank" rel="noopener" class="sidebar__link">Website ansehen ↗</a>
          <button class="sidebar__link" type="button" :disabled="rebuilding" @click="rebuild"
                  title="Alle Seiten neu erzeugen (normalerweise nicht nötig)">
            {{ rebuilding ? 'Erzeuge …' : 'Website neu erzeugen' }}
          </button>
          <button class="sidebar__link" type="button" @click="logout">Abmelden ({{ auth.user }})</button>
        </div>
      </aside>
      <main class="main">
        <RouterView v-if="auth.user || auth.csrf" />
      </main>
    </div>

    <LoginForm v-if="!auth.user" :expired="!!auth.csrf" />
  </template>

  <div class="toasts" aria-live="polite">
    <div v-for="t in toasts" :key="t.id" class="toast" :class="'toast--' + t.type">{{ t.text }}</div>
  </div>
</template>
