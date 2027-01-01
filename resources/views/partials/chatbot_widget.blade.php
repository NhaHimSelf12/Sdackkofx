{{-- SKFX_AI_Support · Floating AI Support ChatBot Widget --}}
<link rel="stylesheet" href="{{ asset('css/chatbot.css') }}?v=2">

@php
  $chatPosClass = match($chatPosition ?? 'above-xmas') {
      'above-tg' => 'is-above-tg',
      'above-xmas' => 'is-above-xmas',
      default => '',
  };
@endphp

<div id="skfxChatRoot" class="skfx-chat-root {{ $chatPosClass }}" data-endpoint="/skfx-ai/chat">
  <!-- Animated Floating Launcher Button -->
  <button type="button" id="skfxChatLauncher" class="skfx-chat-launcher" aria-label="Open SKFX_AI_Support chat">
    <span class="skfx-launcher-avatar" aria-hidden="true">
      <img src="{{ asset('images/sdachkofx-logo.jpg') }}" alt="SKFX_AI_Support" class="skfx-avatar-img">
      <span class="skfx-online-dot"></span>
    </span>
    <span class="skfx-launcher-copy">
      <span class="skfx-launcher-name">SKFX_AI_Support</span>
      <span class="skfx-launcher-sub">AI Assistant · Online</span>
    </span>
  </button>

  <!-- Animated Chat Window -->
  <section id="skfxChatPanel" class="skfx-chat-panel" role="dialog" aria-label="SKFX_AI_Support Chat">
    <header class="skfx-chat-header">
      <div class="skfx-chat-head-left">
        <span class="skfx-chat-head-avatar" aria-hidden="true">
          <img src="{{ asset('images/sdachkofx-logo.jpg') }}" alt="SKFX_AI_Support" class="skfx-avatar-img">
        </span>
        <div>
          <h3 class="skfx-chat-head-title">SKFX_AI_Support</h3>
          <span class="skfx-chat-head-status">
            <span style="width:7px;height:7px;border-radius:99px;background:currentColor;display:inline-block;"></span>
            AI Support · Ask anything
          </span>
        </div>
      </div>
      <div class="skfx-chat-head-actions">
        <button type="button" id="skfxChatClear" class="skfx-head-btn" title="Clear chat" aria-label="Clear chat">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>
          </svg>
        </button>
        <button type="button" id="skfxChatClose" class="skfx-head-btn" title="Close" aria-label="Close chat">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
          </svg>
        </button>
      </div>
    </header>

    <!-- Chat Messages -->
    <div id="skfxChatMessages" class="skfx-chat-messages" aria-live="polite"></div>

    <!-- Preset Quick Titles right above the input box -->
    <div class="skfx-presets-bar">
      <p class="skfx-presets-label">ជ្រើសរើសសំណួររហ័ស · Quick Options</p>
      <button type="button" class="skfx-preset-btn js-skfx-preset"
        data-preset="membership"
        data-title="ចុះឈ្មោះបង្កើត Account trade ដើម្បីទទួលបាន membership">
        <span aria-hidden="true">💼</span>
        <span>ចុះឈ្មោះបង្កើត Account trade ដើម្បីទទួលបាន membership</span>
      </button>
      <button type="button" class="skfx-preset-btn is-admin js-skfx-preset"
        data-preset="admin"
        data-title="ទាក់ទងមកកាន់ Admin ផ្ទាល់ដើម្បីបង្កើតអោយ">
        <span aria-hidden="true">✈️</span>
        <span>ទាក់ទងមកកាន់ Admin ផ្ទាល់ដើម្បីបង្កើតអោយ</span>
      </button>
    </div>

    <!-- Free-Form AI Question Input -->
    <form id="skfxChatForm" class="skfx-chat-form">
      <textarea id="skfxChatInput" class="skfx-chat-input" rows="1" maxlength="2000"
        placeholder="សួរអ្វីក៏បាន... (Ask SKFX_AI_Support anything)"></textarea>
      <button type="submit" id="skfxChatSend" class="skfx-send-btn" aria-label="Send message">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
          <line x1="22" y1="2" x2="11" y2="13"/>
          <polygon points="22 2 15 22 11 13 2 9 22 2"/>
        </svg>
      </button>
    </form>
  </section>
</div>

<script src="{{ asset('js/chatbot.js') }}?v=1" defer></script>
