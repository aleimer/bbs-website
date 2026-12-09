import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router';
import { del, get, notify, notifySaved, onLogin, post, put } from './api.js';

/**
 * Everything an edit form needs: load by id (or start empty), save, delete,
 * field errors, "unsaved changes" warning, Ctrl+S.
 *
 *   const f = useEditForm({ id: () => props.id, endpoint: '/news', empty: () => ({...}),
 *                           onSaved: (item, isNew) => ..., onDeleted: () => ... })
 */
export function useEditForm({ id, endpoint, empty, onSaved, onDeleted, deleteQuestion }) {
  const form = ref(null);
  const errors = ref({});
  const loadError = ref('');
  const saving = ref(false);
  const snapshot = ref('');
  const dirty = computed(() => form.value !== null && JSON.stringify(form.value) !== snapshot.value);

  function accept(item) {
    form.value = item;
    snapshot.value = JSON.stringify(item);
    errors.value = {};
  }

  async function load() {
    loadError.value = '';
    form.value = null;
    try {
      accept(id() ? await get(`${endpoint}/${id()}`) : empty());
    } catch (e) {
      loadError.value = e.message;
    }
  }
  watch(id, load, { immediate: true });
  onLogin(() => { if (!form.value) load(); }); // never reload over unsaved input

  async function save() {
    if (!form.value || saving.value) return;
    saving.value = true;
    errors.value = {};
    const isNew = !id();
    try {
      const res = isNew ? await post(endpoint, form.value) : await put(`${endpoint}/${id()}`, form.value);
      accept(res.item);
      notifySaved(res);
      onSaved?.(res.item, isNew);
    } catch (e) {
      errors.value = e.fields || {};
      notify(e.message, 'error');
    } finally {
      saving.value = false;
    }
  }

  async function remove() {
    if (!id() || !confirm(deleteQuestion?.(form.value) ?? 'Wirklich löschen?')) return;
    try {
      const res = await del(`${endpoint}/${id()}`);
      snapshot.value = JSON.stringify(form.value); // no "unsaved" warning when leaving
      notifySaved(res, 'Gelöscht');
      onDeleted?.();
    } catch (e) {
      notify(e.message, 'error');
    }
  }

  const leaveOk = () => !dirty.value || confirm('Es gibt ungespeicherte Änderungen. Trotzdem verlassen?');
  onBeforeRouteLeave(leaveOk);
  onBeforeRouteUpdate(leaveOk);

  const onKey = (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      save();
    }
  };
  const onUnload = (e) => {
    if (dirty.value) e.preventDefault();
  };
  onMounted(() => {
    window.addEventListener('keydown', onKey);
    window.addEventListener('beforeunload', onUnload);
  });
  onUnmounted(() => {
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('beforeunload', onUnload);
  });

  return { form, errors, loadError, saving, dirty, save, remove, reload: load };
}

/** Slug follows the title until the slug is edited by hand (new items only). */
export function useAutoSlug(form, isNew, slugify) {
  let manual = false;
  watch(() => form.value?.title, (title) => {
    if (isNew() && !manual && form.value) form.value.slug = slugify(title || '');
  });
  return { touched: () => { manual = true; } };
}

/**
 * List with manual order (references, locations): load, filter, move up/down.
 *   const l = useOrderedList({ endpoint: '/projects', order: '/projects-order', pick: (r) => r.items })
 */
export function useOrderedList({ endpoint, order, pick = (r) => r }) {
  const data = ref(null);
  const items = computed(() => (data.value ? pick(data.value) : null));
  const busy = ref(false);

  async function load() {
    try { data.value = await get(endpoint); } catch (e) { notify(e.message, 'error'); }
  }
  onMounted(load);
  onLogin(load);

  async function move(index, delta) {
    const list = [...items.value];
    const to = index + delta;
    if (busy.value || to < 0 || to >= list.length) return;
    [list[index], list[to]] = [list[to], list[index]];
    busy.value = true;
    try {
      const res = await put(order, { ids: list.map((i) => i.id) });
      data.value = res.item;
      notifySaved(res, 'Reihenfolge gespeichert');
    } catch (e) {
      notify(e.message, 'error');
      load();
    } finally {
      busy.value = false;
    }
  }

  return { data, items, busy, load, move };
}
