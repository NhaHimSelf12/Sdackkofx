(function () {
  if (window.__skfxChatbotInit) return;
  window.__skfxChatbotInit = true;

  const STORAGE_KEY = 'skfx-ai-support-history-v1';

  const root = document.getElementById('skfxChatRoot');
  const launcher = document.getElementById('skfxChatLauncher');
  const closeBtn = document.getElementById('skfxChatClose');
  const clearBtn = document.getElementById('skfxChatClear');
  const messagesEl = document.getElementById('skfxChatMessages');
  const form = document.getElementById('skfxChatForm');
  const input = document.getElementById('skfxChatInput');
  const sendBtn = document.getElementById('skfxChatSend');
  const presetBtns = document.querySelectorAll('.js-skfx-preset');

  if (!root || !messagesEl || !form || !input) return;

  const endpoint = root.dataset.endpoint || '/skfx-ai/chat';
  let history = [];
  let busy = false;

  const MEMBERSHIP_TEXT = [
    'សូមអរគុណបងប្អូនដែលបានចូលរួមជាមួយសហគមន៍របស់យើង។ នៅទីនេះ បងប្អូនអាចទទួលបានការវិភាគទីផ្សារមាស (XAUUSD) ព័ត៌មាន Forex គំនិតក្នុងការជួញដូរ ចំណេះដឹង និងការណែនាំពី Admin។',
    '',
    '💼 ប្រភេទគណនីជួញដូរ Goldwell Capital',
    '🔹 Fix Spread 25 | Leverage 1:300',
    '🔹 GW-KH | Spread 20 | Leverage 1:200',
    '🔹 Standard | Spread 30–40 | Leverage 1:800',
    '',
    '📲 បង្កើតគណនីជួញដូរ',
    '🔗 App Goldwell VIP: https://apps.apple.com/kh/app/goldwell-vip/id6791821753',
    '🔗 Link Referral: https://secure.goldwell.global/reffer/2026_iohwkkmc',
    '',
    '⚠️ Forex Trading មានហានិភ័យខ្ពស់ អាចបណ្តាលឱ្យខាតបង់ប្រាក់ សូមជួញដូរដោយការប្រុងប្រយ័ត្ន និងគ្រប់គ្រងហានិភ័យឱ្យបានត្រឹមត្រូវ។',
    '',
    '🔥 NhaFX-Signal | រួមគ្នារៀន រួមគ្នារីកចម្រើន 📈',
  ].join('\n');

  const ADMIN_TEXT = 'សូមចុចលីងខាងក្រោមដើម្បីទាក់ទងមកកាន់ Admin ផ្ទាល់តាម Telegram សម្រាប់ជួយបង្កើត Account trade ជូនបងប្អូន៖\n\n👉 https://t.me/Nhaluckyy168';

  const WELCOME_TEXT = 'សួស្តី! ខ្ញុំជា **SKFX_AI_Support** 🤖✨\nអ្នកអាចចុចជ្រើសរើសប្រធានបទខាងក្រោម ឬសរសេរសួរសំណួរអ្វីក៏បាន (Forex, XAUUSD, ការបង្កើតគណនី, ឬសំណួរទូទៅគ្រប់ប្រភេទ) ខ្ញុំរីករាយនឹងឆ្លើយជូនភ្លាមៗ!';

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatRichText(text) {
    let html = escapeHtml(text);
    // Inline code
    html = html.replace(/`([^`]+)`/g, '<code>$1</code>');
    // Bold
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    // Auto-link URLs safely
    html = html.replace(
      /(https?:\/\/[^\s<]+)/g,
      '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>'
    );
    // Line breaks
    html = html.replace(/\n/g, '<br>');
    return html;
  }

  function buildPresetCardHtml(preset) {
    if (preset === 'membership') {
      return (
        '<div class="skfx-rich-card">' +
          '<div class="skfx-rich-card-head">' +
            '<span class="skfx-app-icon">GW</span>' +
            '<div>' +
              '<p class="skfx-rich-card-title">GOLDWELL VIP App - App Store</p>' +
              '<p class="skfx-rich-card-desc">Download GOLDWELL VIP by Goldwell Capital Co.,Ltd on the App Store. See screenshots, ratings and reviews, user tips and more games like GOLDWELL VIP.</p>' +
            '</div>' +
          '</div>' +
          '<div class="skfx-rich-actions">' +
            '<a class="skfx-cta-btn skfx-cta-primary" href="https://apps.apple.com/kh/app/goldwell-vip/id6791821753" target="_blank" rel="noopener noreferrer">App Store · GOLDWELL VIP</a>' +
            '<a class="skfx-cta-btn skfx-cta-gold" href="https://secure.goldwell.global/reffer/2026_iohwkkmc" target="_blank" rel="noopener noreferrer">Link Referral · Register</a>' +
          '</div>' +
        '</div>'
      );
    }
    if (preset === 'admin') {
      return (
        '<div class="skfx-rich-card">' +
          '<div class="skfx-rich-card-head">' +
            '<span class="skfx-app-icon" style="background:linear-gradient(135deg,#229ED9,#29A9EA);">TG</span>' +
            '<div>' +
              '<p class="skfx-rich-card-title">Admin Direct Support · @Nhaluckyy168</p>' +
              '<p class="skfx-rich-card-desc">ទាក់ទង Admin ផ្ទាល់ដើម្បីជួយបង្កើតគណនីជួញដូរ និងចូលក្រុម VIP Membership</p>' +
            '</div>' +
          '</div>' +
          '<div class="skfx-rich-actions">' +
            '<a class="skfx-cta-btn skfx-cta-tg" href="https://t.me/Nhaluckyy168" target="_blank" rel="noopener noreferrer">ទាក់ទង Admin ផ្ទាល់ (t.me/Nhaluckyy168)</a>' +
          '</div>' +
        '</div>'
      );
    }
    return '';
  }

  function scrollToBottom() {
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  function appendMessage(role, text, preset, skipSave) {
    const wrap = document.createElement('div');
    wrap.className = 'skfx-msg ' + (role === 'user' ? 'is-user' : 'is-bot');

    const bubble = document.createElement('div');
    bubble.className = 'skfx-bubble';
    bubble.innerHTML = formatRichText(text) + (role === 'model' && preset ? buildPresetCardHtml(preset) : '');
    wrap.appendChild(bubble);
    messagesEl.appendChild(wrap);
    scrollToBottom();

    if (!skipSave) {
      history.push({ role: role, text: text, preset: preset || null });
      if (history.length > 24) history = history.slice(-24);
      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(history));
      } catch (e) {}
    }
  }

  function showTyping() {
    const wrap = document.createElement('div');
    wrap.className = 'skfx-msg is-bot';
    wrap.id = 'skfxTypingIndicator';
    wrap.innerHTML = '<div class="skfx-bubble skfx-typing"><span></span><span></span><span></span></div>';
    messagesEl.appendChild(wrap);
    scrollToBottom();
  }

  function hideTyping() {
    const el = document.getElementById('skfxTypingIndicator');
    if (el) el.remove();
  }

  function setBusy(state) {
    busy = state;
    if (sendBtn) sendBtn.disabled = state;
    presetBtns.forEach((b) => { b.disabled = state; });
  }

  function openChat() {
    root.classList.add('is-open');
    setTimeout(() => {
      scrollToBottom();
      input.focus();
    }, 220);
  }

  function closeChat() {
    root.classList.remove('is-open');
  }

  window.openSkfxChatbot = openChat;

  function renderInitial() {
    messagesEl.innerHTML = '';
    try {
      const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
      if (Array.isArray(saved) && saved.length > 0) {
        history = saved;
        history.forEach((m) => appendMessage(m.role, m.text, m.preset, true));
        return;
      }
    } catch (e) {}
    history = [];
    appendMessage('model', WELCOME_TEXT, null, true);
  }

  function triggerPreset(presetKey, title) {
    if (busy) return;
    openChat();
    appendMessage('user', title, null, false);
    setBusy(true);
    showTyping();

    setTimeout(() => {
      hideTyping();
      if (presetKey === 'membership') {
        appendMessage('model', MEMBERSHIP_TEXT, 'membership', false);
      } else if (presetKey === 'admin') {
        appendMessage('model', ADMIN_TEXT, 'admin', false);
      }
      setBusy(false);
    }, 340);
  }

  async function sendFreeMessage(text) {
    const msg = text.trim();
    if (!msg || busy) return;

    const priorHistory = history.slice(-10).map((m) => ({
      role: m.role === 'model' ? 'model' : 'user',
      text: m.text,
    }));

    appendMessage('user', msg, null, false);
    input.value = '';
    input.style.height = 'auto';
    setBusy(true);
    showTyping();

    try {
      const res = await fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: JSON.stringify({
          message: msg,
          history: priorHistory,
        }),
      });

      const data = await res.json().catch(() => ({}));
      hideTyping();

      if (res.ok && data && typeof data.reply === 'string' && data.reply.trim() !== '') {
        appendMessage('model', data.reply.trim(), data.preset || null, false);
      } else {
        appendMessage(
          'model',
          'សូមអភ័យទោស ប្រព័ន្ធកំពុងរវល់បន្តិច សូមព្យាយាមម្តងទៀត ឬទាក់ទង Admin ផ្ទាល់: https://t.me/Nhaluckyy168',
          'admin',
          false
        );
      }
    } catch (err) {
      hideTyping();
      appendMessage(
        'model',
        'មានបញ្ហាការតភ្ជាប់អ៊ីនធឺណិត សូមសាកម្តងទៀត ឬទាក់ទង Admin ផ្ទាល់: https://t.me/Nhaluckyy168',
        'admin',
        false
      );
    } finally {
      setBusy(false);
      input.focus();
    }
  }

  launcher?.addEventListener('click', openChat);
  closeBtn?.addEventListener('click', closeChat);

  clearBtn?.addEventListener('click', () => {
    try { sessionStorage.removeItem(STORAGE_KEY); } catch (e) {}
    history = [];
    messagesEl.innerHTML = '';
    appendMessage('model', WELCOME_TEXT, null, true);
  });

  presetBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      triggerPreset(btn.dataset.preset, btn.dataset.title || btn.textContent.trim());
    });
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    sendFreeMessage(input.value);
  });

  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      sendFreeMessage(input.value);
    }
  });

  input.addEventListener('input', () => {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 96) + 'px';
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && root.classList.contains('is-open')) {
      closeChat();
    }
  });

  renderInitial();
})();
