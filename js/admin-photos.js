/* Boat photo picker in the admin (admin/boat-edit.php). Each photo is shrunk in
   the browser, uploaded on its own, then listed in the form as a hidden
   photos[] field. The first one is the main photo. */
(() => {
  const box = document.querySelector('[data-photos]');
  if (!box) return;
  const form = box.closest('form');
  const list = box.querySelector('[data-photo-list]');
  const input = box.querySelector('[data-photo-input]');
  const drop = box.querySelector('[data-photo-drop]');
  const errorEl = box.querySelector('[data-photo-error]');
  const save = form.querySelector('button[type="submit"]');
  const MAX_SIDE = 1800;
  let pending = 0;

  const showError = (text) => {
    errorEl.textContent = [errorEl.textContent, text].filter(Boolean).join(' ');
    errorEl.classList.toggle('hidden', !errorEl.textContent);
  };
  const clearError = () => { errorEl.textContent = ''; errorEl.classList.add('hidden'); };

  const refresh = () => {
    const tiles = [...list.children];
    tiles.forEach((tile, i) => {
      tile.classList.toggle('is-main', i === 0);
      tile.querySelector('[data-act="main"]').hidden = i === 0;
      tile.querySelector('[data-act="left"]').disabled = i === 0;
      tile.querySelector('[data-act="right"]').disabled = i === tiles.length - 1;
    });
    save.disabled = pending > 0;
  };

  const button = (act, text, label) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.dataset.act = act;
    b.textContent = text;
    b.setAttribute('aria-label', label);
    b.title = label;
    return b;
  };

  const addTile = (src, path) => {
    const tile = document.createElement('li');
    tile.className = 'photo-tile';
    const img = document.createElement('img');
    img.src = src;
    img.alt = '';
    const field = document.createElement('input');
    field.type = 'hidden';
    field.name = 'photos[]';
    field.value = path;
    field.disabled = !path;
    const bar = document.createElement('div');
    bar.className = 'photo-bar';
    bar.append(
      button('left', '←', 'Move earlier'),
      button('right', '→', 'Move later'),
      button('main', 'Make main', 'Use as main photo'),
      button('remove', '✕', 'Remove photo')
    );
    tile.append(img, field, bar);
    tile.classList.toggle('is-uploading', !path);
    list.append(tile);
    return { tile, field };
  };

  // Redraw at a sensible size: phone photos are 5–10 MB, the site needs far less.
  const shrink = async (file) => {
    const url = URL.createObjectURL(file);
    try {
      const img = new Image();
      img.src = url;
      await img.decode();
      const scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
      canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      return await new Promise((ok, no) => canvas.toBlob((b) => (b ? ok(b) : no(new Error())), 'image/jpeg', 0.9));
    } catch {
      throw new Error('it isn\'t a photo this browser can open. Please use JPG, PNG or WebP.');
    } finally {
      URL.revokeObjectURL(url);
    }
  };

  const upload = async (file) => {
    const blob = await shrink(file);
    const preview = URL.createObjectURL(blob);
    const { tile, field } = addTile(preview, '');
    refresh();
    try {
      const data = new FormData();
      data.append('csrf', form.elements.csrf.value);
      data.append('photo', blob, 'photo.jpg');
      const res = await fetch('/admin/photo-upload.php', { method: 'POST', body: data });
      const reply = await res.json().catch(() => ({}));
      if (!reply.path) throw new Error(reply.error || 'the upload failed. Please try again.');
      field.value = reply.path;
      field.disabled = false;
      tile.classList.remove('is-uploading');
    } catch (err) {
      tile.remove();
      throw err instanceof TypeError ? new Error('the connection dropped. Please try again.') : err;
    }
  };

  const addFiles = async (files) => {
    clearError();
    const queue = [...files];
    pending += queue.length;
    refresh();
    for (const file of queue) {
      try { await upload(file); } catch (err) { showError(`${file.name}: ${err.message}`); }
      pending -= 1;
      refresh();
    }
  };

  list.addEventListener('click', (e) => {
    const act = e.target.closest('[data-act]')?.dataset.act;
    const tile = e.target.closest('.photo-tile');
    if (!act || !tile) return;
    if (act === 'remove') tile.remove();
    if (act === 'main') list.prepend(tile);
    if (act === 'left') tile.previousElementSibling?.before(tile);
    if (act === 'right') tile.nextElementSibling?.after(tile);
    refresh();
  });
  input.addEventListener('change', () => { const f = [...input.files]; input.value = ''; addFiles(f); });
  ['dragover', 'dragleave', 'drop'].forEach((type) => drop.addEventListener(type, (e) => {
    e.preventDefault();
    drop.classList.toggle('is-over', type === 'dragover');
    if (type === 'drop') addFiles(e.dataTransfer.files);
  }));

  JSON.parse(box.dataset.photos).forEach((path) => addTile(path, path));
  refresh();
})();
