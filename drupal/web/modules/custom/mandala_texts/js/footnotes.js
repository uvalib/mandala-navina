/**
 * @file
 * Texts footnotes (Sprint 5 TX15): links each citation to its note, and shows
 * the note in a dialog at the bottom of the screen when the citation is
 * clicked (the behaviour Spike 13 S5 verified).
 *
 * Linking. A citation is stored as a plain <footnotes data-value data-text>
 * tag whose data-text is its note's text; CKEditor 5 keeps nothing else on
 * it, so nothing linking it to the note can be stored. The Footnotes filter
 * renders it as a.js-footnote-citation whose title is that text as plain text.
 * Notes are .tx-fn-note elements. A citation links to the first note after it
 * in the document with the same text, or else the nearest one before it: the
 * TX15 rule (first page at or after the citation that defines its key), read
 * on the rendered page. Over all 4,525 migrated citations this finds the
 * transform's own note for 4,366 and a note with identical text (e.g. "Ibid.")
 * for the other 159. The first citation of a note also gets the id the note's
 * back-link points at. D11-made pages have no notes of their own; their
 * notes list (NotesList, TX15 part C) supplies .tx-fn-note items, one per
 * citation, linked the same way.
 *
 * Dialog. One per page, made on first use, with one delegated click handler
 * (the Footnotes module's own dialog repeats per text body and finds it only
 * five ancestors up; Spike 13 S5 finding 6). It shows the linked note; when no
 * note matches (its page is hidden from this viewer, the page is shown on its
 * own, or the note was edited), the citation's own title.
 */
((Drupal, once) => {
  let dialog = null;

  // Text compared without any whitespace: the citation's title and the note's
  // text differ in spacing and line breaks, never in words.
  const norm = (text) => (text || '').replace(/[\s ​]+/g, '');

  // A note's own content: without its back-link, and without later notes
  // that broken D7 markup (unclosed divs) nested inside it.
  function noteCopy(note) {
    const copy = note.cloneNode(true);
    copy.removeAttribute('id');
    copy.querySelectorAll('.tx-fn-backlink, .tx-fn-note, .footnotes__item-backlinks').forEach((el) => el.remove());
    copy.querySelectorAll('[id]').forEach((el) => el.removeAttribute('id'));
    return copy;
  }

  function link(root) {
    const items = root.querySelectorAll('a.js-footnote-citation, .tx-fn-note');
    const notesByText = new Map();
    items.forEach((el, index) => {
      if (el.classList.contains('tx-fn-note')) {
        const key = norm(noteCopy(el).textContent);
        if (!notesByText.has(key)) {
          notesByText.set(key, []);
        }
        notesByText.get(key).push([index, el]);
      }
    });
    // Items of a D11 page's notes list (.tx-fn-list) belong to one citation
    // each, in order: one already taken is skipped, so two citations with the
    // same text ("Ibid.") reach their own items. Migrated notes are shared as
    // before.
    const taken = new Set();
    items.forEach((el, index) => {
      if (!el.classList.contains('js-footnote-citation')) {
        return;
      }
      const candidates = notesByText.get(norm(el.getAttribute('title'))) || [];
      const after = candidates.find(([i, note]) => i > index && !taken.has(note))
        || candidates.find(([i]) => i > index);
      const match = after || candidates[candidates.length - 1];
      if (match && match[1].closest('.tx-fn-list')) {
        taken.add(match[1]);
      }
      // The Footnotes filter's hashed id points nowhere useful.
      el.removeAttribute('id');
      if (!match) {
        return;
      }
      const note = match[1];
      el.setAttribute('href', `#${note.id}`);
      const back = Array.from(note.querySelectorAll('.tx-fn-backlink[href]'))
        .find((a) => a.closest('.tx-fn-note') === note);
      const backId = back ? back.getAttribute('href').replace(/^#/, '') : '';
      if (backId && !document.getElementById(backId)) {
        el.id = backId;
      }
    });
  }

  function getDialog() {
    if (dialog) {
      return dialog;
    }
    dialog = document.createElement('dialog');
    dialog.className = 'footnotes__dialog tx-fn-dialog';
    dialog.setAttribute('aria-labelledby', 'tx-fn-dialog-number');
    const form = document.createElement('form');
    form.method = 'dialog';
    form.className = 'footnotes__dialog-form';
    const number = document.createElement('div');
    number.className = 'footnotes__dialog-citation-number';
    number.id = 'tx-fn-dialog-number';
    const text = document.createElement('div');
    text.className = 'footnotes__dialog-text';
    const close = document.createElement('button');
    close.className = 'footnotes__dialog-close';
    close.textContent = Drupal.t('Close');
    form.append(number, text, close);
    dialog.append(form);
    // A click outside the form (on the backdrop) closes the dialog.
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) {
        dialog.close();
      }
    });
    document.body.append(dialog);
    return dialog;
  }

  function show(citation) {
    const d = getDialog();
    d.querySelector('.footnotes__dialog-citation-number').textContent = citation.textContent.trim();
    const text = d.querySelector('.footnotes__dialog-text');
    const id = (citation.getAttribute('href') || '').replace(/^#/, '');
    const note = id ? document.getElementById(id) : null;
    if (note && note.classList.contains('tx-fn-note')) {
      text.replaceChildren(...noteCopy(note).childNodes);
    } else {
      text.textContent = citation.getAttribute('title') || '';
    }
    if (!d.open) {
      d.showModal();
    }
  }

  Drupal.behaviors.mandalaTextsFootnotes = {
    attach(context) {
      once('tx-fn', 'body', context).forEach((body) => {
        link(body);
        body.addEventListener('click', (event) => {
          const citation = event.target.closest('a.js-footnote-citation');
          if (!citation) {
            return;
          }
          event.preventDefault();
          show(citation);
        });
      });
    },
  };
})(Drupal, once);
