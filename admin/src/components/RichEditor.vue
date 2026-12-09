<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import LinkDialog from './LinkDialog.vue';
import MediaPicker from './MediaPicker.vue';

/**
 * Rich-text editor. Produces exactly the HTML the server accepts
 * (backend/src/Html.php): headings, lists, links, images, tables, quotes.
 * minimal: no headings/tables/images (e.g. event descriptions).
 * allowH1: offers "Überschrift 1" (home intro only, the page title is h1 elsewhere).
 */
const model = defineModel({ type: String, default: '' });
const props = defineProps({ minimal: Boolean, allowH1: Boolean, label: String, error: String });

const levels = props.allowH1 ? [1, 2, 3, 4] : [2, 3, 4];
const sourceMode = ref(false);
const source = ref('');
const linkOpen = ref(false);
const imageOpen = ref(false);

const clean = (html) => (html === '<p></p>' ? '' : html);

const editor = useEditor({
  content: model.value,
  extensions: [
    StarterKit.configure({
      heading: { levels },
      codeBlock: false,
      link: { openOnClick: false, autolink: true, defaultProtocol: 'https', HTMLAttributes: { target: null, rel: null, class: null } },
    }),
    Image.configure({ inline: true, allowBase64: false }),
    TableKit.configure({ table: { resizable: false } }),
    Subscript,
    Superscript,
  ],
  onUpdate: ({ editor: e }) => { model.value = clean(e.getHTML()); },
});

// Content replaced from outside (e.g. another item loaded): update the editor.
watch(model, (v) => {
  const e = editor.value;
  if (e && !e.isDestroyed && v !== clean(e.getHTML())) e.commands.setContent(v || '', { emitUpdate: false });
});

onBeforeUnmount(() => editor.value?.destroy());

const run = () => editor.value.chain().focus();
const active = (name, attrs) => editor.value?.isActive(name, attrs);

function blockType() {
  for (const l of levels) if (active('heading', { level: l })) return 'h' + l;
  return 'p';
}
function setBlock(v) {
  if (v === 'p') run().setParagraph().run();
  else run().toggleHeading({ level: Number(v.slice(1)) }).run();
}

function applyLink(href, label) {
  linkOpen.value = false;
  if (!href) run().extendMarkRange('link').unsetLink().run();
  else if (editor.value.state.selection.empty && !active('link')) {
    // Nothing selected: insert the page title / file name / address as link text.
    const text = label || href.replace(/^mailto:|^tel:/, '');
    run().insertContent({ type: 'text', text, marks: [{ type: 'link', attrs: { href } }] }).run();
  } else run().extendMarkRange('link').setLink({ href }).run();
}

function insertImage(f) {
  imageOpen.value = false;
  const alt = prompt('Bildbeschreibung (für Suchmaschinen und Screenreader):', '') ?? '';
  run().setImage({ src: f.url, alt }).run();
}

function toggleSource() {
  if (!sourceMode.value) {
    source.value = model.value.replace(/<\/(p|h[1-4]|li|ul|ol|table|tr|blockquote)>/g, '</$1>\n');
  } else {
    editor.value.commands.setContent(source.value, { emitUpdate: true });
  }
  sourceMode.value = !sourceMode.value;
}
</script>

<template>
  <div class="field">
    <span v-if="label">{{ label }}</span>
    <div class="rte" :class="{ 'has-error': error }">
      <!-- mousedown.prevent on buttons keeps the cursor in the text while using the toolbar -->
      <div v-if="editor" class="rte__toolbar" role="toolbar" @mousedown="$event.target.closest('button') && $event.preventDefault()">
        <template v-if="!sourceMode">
          <select v-if="!minimal" :value="blockType()" title="Absatzformat" @change="setBlock($event.target.value)">
            <option value="p">Text</option>
            <option v-for="l in levels" :key="l" :value="'h' + l">Überschrift {{ l }}</option>
          </select>
          <span class="rte__group">
            <button type="button" :class="{ on: active('bold') }" title="Fett (Strg+B)" @click="run().toggleBold().run()"><b>B</b></button>
            <button type="button" :class="{ on: active('italic') }" title="Kursiv (Strg+I)" @click="run().toggleItalic().run()"><i>I</i></button>
            <button type="button" :class="{ on: active('underline') }" title="Unterstrichen (Strg+U)" @click="run().toggleUnderline().run()"><u>U</u></button>
            <button type="button" :class="{ on: active('superscript') }" title="Hochgestellt (z. B. m²)" @click="run().toggleSuperscript().run()">x²</button>
            <button type="button" :class="{ on: active('subscript') }" title="Tiefgestellt (z. B. CO₂)" @click="run().toggleSubscript().run()">x₂</button>
          </span>
          <span class="rte__group">
            <button type="button" :class="{ on: active('bulletList') }" title="Aufzählung" @click="run().toggleBulletList().run()">• Liste</button>
            <button type="button" :class="{ on: active('orderedList') }" title="Nummerierte Liste" @click="run().toggleOrderedList().run()">1. Liste</button>
            <button v-if="!minimal" type="button" :class="{ on: active('blockquote') }" title="Zitat" @click="run().toggleBlockquote().run()">❝</button>
          </span>
          <span class="rte__group">
            <button type="button" :class="{ on: active('link') }" title="Link (Seite, Datei, E-Mail, extern)" @click="linkOpen = true">Link</button>
            <button v-if="!minimal" type="button" title="Bild einfügen" @click="imageOpen = true">Bild</button>
            <button v-if="!minimal && !active('table')" type="button" title="Tabelle einfügen"
                    @click="run().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()">Tabelle</button>
            <button v-if="!minimal" type="button" title="Trennlinie" @click="run().setHorizontalRule().run()">―</button>
          </span>
          <span v-if="active('table')" class="rte__group rte__group--table">
            <button type="button" title="Zeile darunter einfügen" @click="run().addRowAfter().run()">+ Zeile</button>
            <button type="button" title="Spalte rechts einfügen" @click="run().addColumnAfter().run()">+ Spalte</button>
            <button type="button" title="Zeile löschen" @click="run().deleteRow().run()">− Zeile</button>
            <button type="button" title="Spalte löschen" @click="run().deleteColumn().run()">− Spalte</button>
            <button type="button" title="Kopfzeile an/aus" @click="run().toggleHeaderRow().run()">Kopf</button>
            <button type="button" title="Tabelle löschen" @click="run().deleteTable().run()">Tabelle ✕</button>
          </span>
          <span class="rte__group">
            <button type="button" title="Rückgängig (Strg+Z)" :disabled="!editor.can().undo()" @click="run().undo().run()">↶</button>
            <button type="button" title="Wiederholen (Strg+Y)" :disabled="!editor.can().redo()" @click="run().redo().run()">↷</button>
          </span>
        </template>
        <span class="grow"></span>
        <button type="button" class="rte__source" :class="{ on: sourceMode }" title="HTML-Quelltext bearbeiten" @click="toggleSource">
          {{ sourceMode ? 'Zurück zum Editor' : 'HTML' }}
        </button>
      </div>
      <textarea v-if="sourceMode" v-model="source" class="rte__html" spellcheck="false"></textarea>
      <EditorContent v-show="!sourceMode" :editor="editor" class="rte__content prose" />
    </div>
    <small v-if="error" class="error">{{ error }}</small>

    <LinkDialog v-if="linkOpen" :href="editor?.getAttributes('link').href || ''" @apply="applyLink" @close="linkOpen = false" />
    <MediaPicker v-if="imageOpen" only="image" title="Bild einfügen" @pick="insertImage" @close="imageOpen = false" />
  </div>
</template>
