<script setup>
import { computed, ref, watch } from 'vue';
import { buildTree } from '../stores.js';

/**
 * Page tree = menu. Drag a page onto another one:
 *   upper quarter → before it, lower quarter → after it, middle → as sub-page.
 * Emits 'move' with the complete new order [{id, parent_id, sort}].
 */
const props = defineProps({ pages: Array, currentId: Number });
const emit = defineEmits(['move']);

const STORE = 'bbs-admin-open';
const open = ref(new Set(JSON.parse(localStorage.getItem(STORE) || '[]')));
watch(open, (s) => localStorage.setItem(STORE, JSON.stringify([...s])), { deep: true });

const query = ref('');
const tree = computed(() => buildTree(props.pages));

// Visible rows in order (respecting collapsed nodes and the search).
const rows = computed(() => {
  const q = query.value.trim().toLowerCase();
  const out = [];
  const walk = (nodes) => nodes.forEach((n) => {
    const match = !q || (n.menu_title + ' ' + n.title + ' ' + n.path).toLowerCase().includes(q);
    if (match) out.push(n);
    if (n.children.length && (q || open.value.has(n.id))) walk(n.children);
  });
  walk(tree.value);
  return out;
});

// Always show where the current page is.
watch(() => [props.currentId, props.pages.length], () => {
  const byId = new Map(props.pages.map((p) => [p.id, p]));
  let p = byId.get(byId.get(props.currentId)?.parent_id);
  while (p) { open.value.add(p.id); p = byId.get(p.parent_id); }
}, { immediate: true });

function toggle(id) {
  open.value.has(id) ? open.value.delete(id) : open.value.add(id);
}

/* -------------------------------------------------------------- drag & drop */

const dragId = ref(null);
const drop = ref(null); // { id, pos: 'before' | 'after' | 'inside' }

function isDescendant(id, ofId) {
  const byId = new Map(props.pages.map((p) => [p.id, p]));
  for (let p = byId.get(id); p; p = byId.get(p.parent_id)) if (p.id === ofId) return true;
  return false;
}

function onDragStart(e, n) {
  dragId.value = n.id;
  e.dataTransfer.effectAllowed = 'move';
  e.dataTransfer.setData('text/plain', String(n.id));
}
function onDragOver(e, n) {
  if (dragId.value === null || isDescendant(n.id, dragId.value)) { drop.value = null; return; }
  e.preventDefault();
  const r = e.currentTarget.getBoundingClientRect();
  const y = (e.clientY - r.top) / r.height;
  drop.value = { id: n.id, pos: y < 0.25 ? 'before' : y > 0.75 ? 'after' : 'inside' };
}
function onDragEnd() {
  dragId.value = null;
  drop.value = null;
}
function onDrop(e) {
  e.preventDefault();
  const d = drop.value;
  const id = dragId.value;
  onDragEnd();
  if (!d || id === null || d.id === id) return;

  // Children lists by parent, without the moved page.
  const kids = new Map();
  for (const p of [...props.pages].sort((a, b) => a.sort - b.sort || a.id - b.id)) {
    if (p.id === id) continue;
    const k = p.parent_id ?? 0;
    if (!kids.has(k)) kids.set(k, []);
    kids.get(k).push(p.id);
  }
  const target = props.pages.find((p) => p.id === d.id);
  let parent; let list;
  if (d.pos === 'inside') {
    parent = target.id;
    list = kids.get(parent) ?? [];
    list.push(id);
    open.value.add(parent);
  } else {
    parent = target.parent_id ?? 0;
    list = kids.get(parent) ?? [];
    list.splice(list.indexOf(target.id) + (d.pos === 'after' ? 1 : 0), 0, id);
  }
  kids.set(parent, list);

  const items = [];
  for (const [k, ids] of kids) ids.forEach((pid, i) => items.push({ id: pid, parent_id: k === 0 ? null : k, sort: (i + 1) * 10 }));
  if (!items.some((i) => i.id === id)) items.push({ id, parent_id: parent === 0 ? null : parent, sort: 10 });
  emit('move', items, id);
}
</script>

<template>
  <div class="tree">
    <input v-model="query" type="search" placeholder="Seite suchen …" class="tree__search">
    <ul class="tree__list" @dragover.prevent @drop="onDrop">
      <li v-for="n in rows" :key="n.id"
          class="tree__row"
          :class="{
            'is-current': n.id === currentId,
            'is-dragging': n.id === dragId,
            ['drop-' + drop?.pos]: drop?.id === n.id,
            'is-hidden': n.menu !== 'main',
            'is-draft': !n.published,
          }"
          :style="{ '--depth': query ? 0 : n.depth }"
          :draggable="!query"
          @dragstart="onDragStart($event, n)" @dragover="onDragOver($event, n)" @dragend="onDragEnd">
        <button v-if="n.children.length && !query" type="button" class="tree__toggle"
                :aria-label="open.has(n.id) ? 'Zuklappen' : 'Aufklappen'" @click="toggle(n.id)">
          {{ open.has(n.id) ? '▾' : '▸' }}
        </button>
        <span v-else class="tree__toggle"></span>
        <RouterLink :to="`/seiten/${n.id}`" class="tree__link" draggable="false">
          {{ n.menu_title || n.title }}
          <small v-if="query" class="muted">{{ n.path }}</small>
        </RouterLink>
        <span class="tree__badges">
          <span v-if="!n.published" class="badge">Entwurf</span>
          <span v-if="n.link_url" class="badge" :title="n.link_url">Link</span>
          <span v-if="n.listing === 'projects'" class="badge badge--info" title="Zeigt automatisch die Referenzen">Referenzen</span>
          <span v-if="n.listing === 'contact'" class="badge badge--info" title="Zeigt automatisch Standorte und Kontaktformular">Kontakt</span>
          <span v-if="n.menu === 'footer'" class="badge">Fußzeile</span>
          <span v-else-if="n.menu === 'none'" class="badge" title="Nicht im Menü">verborgen</span>
        </span>
      </li>
    </ul>
    <p class="hint">Ziehen zum Sortieren: auf den oberen/unteren Rand einer Seite = davor/dahinter, auf die Mitte = als Unterseite.</p>
  </div>
</template>
