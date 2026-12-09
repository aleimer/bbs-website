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
    { path: '/termine', component: () => import('./views/EventsList.vue') },
    { path: '/termine/neu', component: () => import('./views/EventEdit.vue'), props: { id: null } },
    { path: '/termine/:id(\\d+)', component: () => import('./views/EventEdit.vue'), props: (r) => ({ id: Number(r.params.id) }) },
    { path: '/medien', component: () => import('./views/MediaView.vue') },
    { path: '/einstellungen', component: () => import('./views/SettingsView.vue') },
    { path: '/:rest(.*)*', redirect: '/seiten' },
  ],
});
