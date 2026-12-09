import { createRouter, createWebHashHistory } from 'vue-router';

// Hash URLs (#/seiten/12): no server rewrite rules needed.
export const router = createRouter({
  history: createWebHashHistory(),
  routes: [
    { path: '/', redirect: '/seiten' },
    {
      path: '/seiten',
      component: () => import('./views/PagesView.vue'),
      children: [
        { path: '', component: () => import('./views/PagesHint.vue') },
        { path: 'neu', component: () => import('./views/PageEdit.vue'), props: (r) => ({ id: null, parent: r.query.parent ? Number(r.query.parent) : null }) },
        { path: ':id(\\d+)', component: () => import('./views/PageEdit.vue'), props: (r) => ({ id: Number(r.params.id) }) },
      ],
    },
    { path: '/aktuelles', component: () => import('./views/NewsList.vue') },
    { path: '/aktuelles/neu', component: () => import('./views/NewsEdit.vue'), props: { id: null } },
    { path: '/aktuelles/:id(\\d+)', component: () => import('./views/NewsEdit.vue'), props: (r) => ({ id: Number(r.params.id) }) },
    { path: '/referenzen', component: () => import('./views/ProjectsList.vue') },
    { path: '/referenzen/neu', component: () => import('./views/ProjectEdit.vue'), props: { id: null } },
    { path: '/referenzen/:id(\\d+)', component: () => import('./views/ProjectEdit.vue'), props: (r) => ({ id: Number(r.params.id) }) },
    { path: '/kontakt', component: () => import('./views/LocationsList.vue') },
    { path: '/kontakt/neu', component: () => import('./views/LocationEdit.vue'), props: { id: null } },
    { path: '/kontakt/:id(\\d+)', component: () => import('./views/LocationEdit.vue'), props: (r) => ({ id: Number(r.params.id) }) },
    { path: '/nachrichten', component: () => import('./views/MessagesView.vue') },
    { path: '/medien', component: () => import('./views/MediaView.vue') },
    { path: '/einstellungen', component: () => import('./views/SettingsView.vue') },
    { path: '/:rest(.*)*', redirect: '/seiten' },
  ],
});
