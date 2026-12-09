import { reactive } from 'vue';
import { get, notify } from './api.js';

/** All pages (flat list from the API), shared by the tree, the editor and the link dialog. */
export const pages = reactive({ list: [], loaded: false });

export async function loadPages() {
  try {
    pages.list = await get('/pages');
    pages.loaded = true;
  } catch (e) {
    notify(e.message, 'error');
  }
}

/** Nested tree: [{ ...page, children: [...] }], sorted. */
export function buildTree(list) {
  const byParent = new Map();
  for (const p of list) {
    const k = p.parent_id ?? 0;
    if (!byParent.has(k)) byParent.set(k, []);
    byParent.get(k).push(p);
  }
  const walk = (parent, depth) => (byParent.get(parent) || [])
    .sort((a, b) => a.sort - b.sort || a.id - b.id)
    .map((p) => ({ ...p, depth, children: walk(p.id, depth + 1) }));
  return walk(0, 0);
}

/** Page options for <select>s: indented titles in tree order. */
export function pageOptions(list) {
  const out = [];
  const walk = (nodes) => nodes.forEach((n) => {
    out.push({ id: n.id, path: n.path, label: ' '.repeat(n.depth) + (n.menu_title || n.title), link: n.link_url });
    walk(n.children);
  });
  walk(buildTree(list));
  return out;
}
