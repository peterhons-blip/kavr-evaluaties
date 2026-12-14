<style>
.nav-section{margin:2px 0;min-width:0;color:#d5e1ec}
.nav-section-summary{display:flex;align-items:center;gap:10px;list-style:none;padding:9px 12px;min-height:38px;border-radius:8px;color:#d5e1ec;font-size:13px;font-weight:600;letter-spacing:0;text-transform:none;cursor:pointer;user-select:none}
.nav-section-summary::-webkit-details-marker{display:none}.nav-section-summary::marker{content:""}
.nav-section-summary:hover{background:#ffffff12;color:white}
.nav-section-summary:focus-visible{outline:2px solid #80d7d2;outline-offset:1px}
.nav-section-icon{width:22px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;line-height:1;color:#9eb8ce}
.nav-section-title{flex:1;min-width:0;line-height:1.35;overflow-wrap:anywhere}
.nav-section-chevron{flex-shrink:0;color:#8da9bf;transition:transform .15s ease}
.nav-section[open]>.nav-section-summary>.nav-section-chevron{transform:rotate(90deg)}
.nav-section-active>.nav-section-summary{background:#ffffff0b;color:#a5ebe3}
.nav-section-active>.nav-section-summary>.nav-section-icon{color:#a5ebe3}
.nav-section-links{margin:3px 0 6px 22px;padding-left:8px;border-left:1px solid #ffffff20;min-width:0}
.nav-section-links>.nav-link,.nav-section-links>.nav-item,.nav-section-links>.nav-disabled{padding:7px 8px;gap:8px;font-size:12px;line-height:1.4;min-height:32px;white-space:normal}
.nav-section-links>.nav-link>.nav-icon,.nav-section-links>.nav-item>.nav-icon,.nav-section-links>.nav-disabled>.nav-icon{font-size:15px;width:19px;flex-shrink:0}
.nav-section-links>.nav-disabled{opacity:.55}
.nav-subheading{border-top:1px solid #ffffff20;margin:8px 8px 3px;padding:8px 0 2px;color:#a6bbce;font-size:10px;font-weight:600;letter-spacing:0;text-transform:none}
@media(prefers-reduced-motion:reduce){.nav-section-chevron{transition:none}}
@media(min-width:651px) and (max-width:1000px){
    body:has(.sidebar-menu){grid-template-columns:215px minmax(0,1fr);background:linear-gradient(to right,#142b45 0 215px,#f1f5f9 215px 100%)}
    .sidebar-menu .nav-text{display:inline}.sidebar-menu .nav-item{justify-content:flex-start;padding:8px 10px}.sidebar-menu{padding:12px 8px}
    .sidebar:has(.sidebar-menu) .brand-logo{width:145px}
}
@media(max-width:730px){.nav:has(.nav-section){display:block}.nav .nav-section-links>.nav-disabled{display:flex}}
@media(max-width:650px){.sidebar:has(.sidebar-menu){display:block}.sidebar-menu:has(.nav-section){display:block;padding:8px 12px}.sidebar-menu .nav-text{display:inline}.sidebar-menu .nav-item{justify-content:flex-start;width:100%;padding:8px 10px}.sidebar-menu .nav-section-links>.nav-item{padding:7px 8px}}
.nav>.nav-link,.sidebar-menu>.nav-item{gap:10px;padding:9px 12px;min-height:38px;font-size:13px;font-weight:600;line-height:1.4;border-radius:8px;margin-bottom:3px}
.nav>.nav-link>.nav-icon,.sidebar-menu>.nav-item>.nav-icon{display:inline-flex;align-items:center;justify-content:center;width:22px;flex-shrink:0}
.nav-section-title{text-transform:none;letter-spacing:0}
</style>
