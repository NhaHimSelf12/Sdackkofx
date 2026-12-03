<div id="supportModal" onclick="if(event.target===this)this.style.display='none'" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.75); backdrop-filter:blur(6px); z-index:9999; justify-content:center; align-items:center; padding:16px;">
    <div style="background:var(--surface); padding:28px; border-radius:16px; text-align:center; max-width:380px; width:100%; position:relative; border: 1px solid var(--line, var(--border)); box-shadow: 0 24px 60px rgba(0,0,0,0.45);">
        <button type="button" onclick="document.getElementById('supportModal').style.display='none'" aria-label="Close" style="position:absolute; top:14px; right:14px; width:32px; height:32px; border-radius:8px; background:var(--raised); border:1px solid var(--line, var(--border)); color:var(--text); font-size:20px; cursor:pointer; line-height:1; display:grid; place-items:center;">&times;</button>
        <h3 style="margin:0; color:var(--text); font-size:20px; font-weight:700;">Support SdachKoFX ☕</h3>
        <img src="{{ asset('images/qr-support.png') }}" alt="Support QR Code" style="width:100%; max-width:240px; border-radius:12px; margin:20px auto; display:block; border:1px solid var(--line, var(--border)); box-shadow: 0 6px 20px rgba(0,0,0,0.18);">
        <p style="color:var(--muted, var(--text-2)); font-size:14px; line-height:1.65; margin:0;">នេះជា QR code របស់ខ្ញុំចាំជួយ Support កាហ្វេខ្ញុំផងបាទ! ☕️ អរគុណច្រើន 🙏</p>
    </div>
</div>
