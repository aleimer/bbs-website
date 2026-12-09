<script setup>
import { ref, onMounted } from 'vue';
import { auth, post } from '../api.js';

defineProps({ expired: Boolean });

const username = ref('');
const password = ref('');
const error = ref('');
const busy = ref(false);
const userInput = ref(null);

onMounted(() => userInput.value?.focus());

async function submit() {
  busy.value = true;
  error.value = '';
  try {
    const r = await post('/login', { username: username.value, password: password.value });
    auth.user = r.user;
    auth.csrf = r.csrf;
    password.value = '';
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="login-backdrop">
    <form class="login card" @submit.prevent="submit">
      <img src="/logo.svg" alt="" width="48" height="48">
      <h1>BBS Admin</h1>
      <p v-if="expired" class="muted">Die Sitzung ist abgelaufen. Bitte erneut anmelden – ungespeicherte Eingaben bleiben erhalten.</p>
      <label class="field">
        <span>Benutzername</span>
        <input ref="userInput" v-model="username" autocomplete="username" required>
      </label>
      <label class="field">
        <span>Passwort</span>
        <input v-model="password" type="password" autocomplete="current-password" required>
      </label>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <button class="btn btn--primary" :disabled="busy">{{ busy ? 'Anmelden …' : 'Anmelden' }}</button>
    </form>
  </div>
</template>
