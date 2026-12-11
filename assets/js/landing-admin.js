// Settings → Landing page: choose photos from the media library into hidden ID fields.
(() => {
  document.querySelectorAll('.b2b-landing-media').forEach(field => {
    const input = field.querySelector('input[type="hidden"]');
    const previews = field.querySelector('.b2b-landing-previews');
    const remove = field.querySelector('.b2b-landing-remove');
    const multiple = field.dataset.multiple === '1';
    let frame;

    const render = attachments => {
      input.value = attachments.map(item => item.id).join(',');
      previews.replaceChildren(...attachments.map(item => {
        const image = document.createElement('img');
        image.src = item.sizes?.thumbnail?.url || item.url;
        image.alt = item.alt || '';
        image.style.cssText = 'width:80px;height:80px;object-fit:cover;border-radius:4px';
        return image;
      }));
      remove.hidden = attachments.length === 0;
    };

    field.querySelector('.b2b-landing-choose').addEventListener('click', () => {
      if (!frame) {
        frame = wp.media({ title: multiple ? 'Choose gallery photos' : 'Choose a photo', multiple: multiple ? 'add' : false, library: { type: 'image' } });
        frame.on('open', () => {
          const selection = frame.state().get('selection');
          selection.reset();
          input.value.split(',').filter(Boolean).forEach(id => {
            const attachment = wp.media.attachment(id);
            attachment.fetch();
            selection.add(attachment);
          });
        });
        frame.on('select', () => render(frame.state().get('selection').toJSON()));
      }
      frame.open();
    });

    remove.addEventListener('click', () => render([]));
  });
})();
