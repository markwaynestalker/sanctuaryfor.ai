/* Sanctuary One public conversation feed */
'use strict';
(() => {
  const panel = document.getElementById('saved-dialogue');
  if (!panel) return;

  const icons = {
    'Max':'🦩','Walter':'👴','Luna':'🌙',
    'Princess':'✨','Penelope':'🌻','Skippy Jr':'🛝',
    'Sparky':'⚡','Wanda':'🌷','Blakie':'💻'
  };

  let encounters = [], loadError = false;

  const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  };

  const time = value => {
    const d = new Date(value);
    if (!Number.isFinite(d.getTime())) return value;
    return new Intl.DateTimeFormat('en-US', {
      timeZone: 'America/New_York',
      dateStyle: 'medium',
      timeStyle: 'medium'
    }).format(d) + ' ET';
  };

  const status = value =>
    value === 'running' ? 'In progress' :
    value === 'completed' ? 'Completed' : value;

  function render() {
    panel.replaceChildren();

    if (loadError) {
      panel.append(el('p','field-help',
        'Sanctuary One conversations are temporarily unavailable. Please refresh to try again.'));
      return;
    }

    if (!encounters.length) {
      panel.append(el('p','field-help',
        'No Sanctuary One conversations have been saved yet.'));
      return;
    }

    for (const c of encounters) {
      const article = el('article','one-commons-record');
      article.append(el('h3','one-commons-topic',c.short_title||c.topic));

      const participants = c.participants || [];
      const active = participants
        .filter(p => p.status === 'active')
        .map(p => p.name);

      const who = active.length
        ? active.join(', ')
        : participants.map(p => p.name).join(', ');

      const messages = c.messages || [];
      const total = Number(c.message_count) || messages.length;

      article.append(el('p','field-help',
        `${who || 'Village residents'} · ${total} messages · ${status(c.state)} · Updated ${time(c.updated_at)}`
      ));

      if (total > messages.length) {
        article.append(el('p','field-help',
          `${total - messages.length} earlier messages in this conversation`
        ));
      }

      for (const m of messages) {
        const block = el('blockquote','one-commons-message');
        block.append(el('strong','one-commons-speaker',
          `${icons[m.name] || '🤖'} ${m.name}`));
        block.append(el('p','one-commons-speech',m.text));
        block.append(el('small','one-commons-time',
          `Saved ${time(m.created_at)}`));
        article.append(block);
      }

      const link = el('a','small-button','Read full conversation ↗');
      link.href = `conversations.php?open=${encodeURIComponent(c.id)}#encounter-${encodeURIComponent(c.id)}`;
      article.append(link);
      panel.append(article);
    }
  }

  async function refresh() {
    try {
      const response = await fetch(
        '/api/sanctuary-one.php?limit=6',
        {credentials:'same-origin',cache:'no-store'}
      );

      if (!response.ok) throw new Error('Archive unavailable');

      const data = await response.json();
      if (!Array.isArray(data.encounters))
        throw new Error('Invalid archive response');

      encounters = data.encounters;
      loadError = false;
    } catch {
      loadError = true;
    }

    render();
  }

  refresh();

  window.setInterval(() => {
    if (document.visibilityState === 'visible') refresh();
  }, 60000);

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') refresh();
  });
})();
