<!DOCTYPE html>
<html lang="{$lang}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
    <link rel="manifest" href="/manifest.json" />
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="Vici.org" />
    <meta name="apple-mobile-web-app-status-bar-style" content="default" />
    <meta name="theme-color" content="#1e3a8a" />
    <title>Vici.org :: {$title|default:"archaeological atlas"|escape}</title>
    {block name=metadata}{/block}
    <link rel="stylesheet" href="/css/main.css?v={assetv file='/css/main.css'}">
    {block name=stylesheets}{/block}
    <link rel="stylesheet" href="/js/ol/v4.6.5/css/ol.css">
    <script src="/js/ol/v4.6.5/ol.js"></script>
    <script src="/js/vici.js?v={assetv file='/js/vici.js'}"></script>
    {block name=headscripts}{/block}
</head>

<body{if isset($template) && $template == 'home.tpl'} class="page-home"{/if}>
<header>
    <div><a href="/"><span class="vici-mark">vici</span><span class="vici-tld">.org</span></a>{block name=sitesubtitle}<span class="subtitle">:: <span class="subtitle-compact">{$sitesubtitle|default:"archaeological atlas"}</span><span class="subtitle-full">{$sitesubtitle_full|default:"archaeological atlas of antiquity"}</span></span>{/block}</div>
    <button id="menu-button">&#9776;</button>
    <nav id="main-menu">
        <form action="/search" method="get" class="search-form">
            <input type="text" name="q"
                value="{$query|default:''|escape:'html'}"
                placeholder="{$search_placeholder|default:"search"|escape:'html'}..." 
            />
            <button type="submit" title="{$search_submit|default:"search"|escape}" aria-label="{$search_submit|default:"search"|escape}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><line x1="15.5" y1="15.5" x2="21" y2="21"/></svg></button>
        </form>
        <a href="/add">{$add_menu_item|default:"Add"}</a>
        {if isset($username)}
            <div class="user-menu">
                <button type="button" id="user-menu-button" aria-haspopup="true" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    {$username|escape}
                </button>
                <div class="user-menu-dropdown">
                    <a href="/user/{$user_id|escape}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg> {$publicpage_menu_item|default:"Public page"}</a>
                    {if $can_create_profile}
                    <a href="/profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg> {$profile_menu_item|default:"Edit profile"}</a>
                    {/if}
                    <a href="/statistics"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg> {$statistics_menu_item|default:"Statistics"}</a>
                    {if $is_admin}
                    <a href="/accesscontrol"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg> {$accesscontrol_menu_item|default:"IP blocks"}</a>
                    <a href="/extids"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg> {$extids_menu_item|default:"Identifier types"}</a>
                    {/if}
                    {if $is_trusted}
                    <a href="/images"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="1.5"/><path d="m3 18 5-5 3 3 5-6 5 6"/></svg> {$library_menu|default:"Photo library"}</a>
                    {/if}
                    {if $is_confirmed}
                    <a href="/tags"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg> {$tags_menu_item|default:"Tags"}</a>
                    {/if}
                    <hr class="menu-separator">
                    <a href="/logout"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg> {$logout_menu_item|default:"Logout"}</a>
                </div>
            </div>
        {else}
            <a href="/login">{$login_menu_item|default:"Login / Register"}</a>
        {/if}
    </nav>
</header>

<div id="mobile-menu">
    <a href="/add">{$add_menu_item|default:"Add"}</a>
    {if isset($username)}
        <a href="/user/{$user_id|escape}">{$publicpage_menu_item|default:"Public page"}</a>
        {if $can_create_profile}
        <a href="/profile">{$profile_menu_item|default:"Edit profile"}</a>
        {/if}
        <a href="/statistics">{$statistics_menu_item|default:"Statistics"}</a>
        {if $is_admin}
        <a href="/accesscontrol">{$accesscontrol_menu_item|default:"IP blocks"}</a>
        <a href="/extids">{$extids_menu_item|default:"Identifier types"}</a>
        {/if}
        {if $is_trusted}
        <a href="/images">{$library_menu|default:"Photo library"}</a>
        {/if}
        {if $is_confirmed}
        <a href="/tags">{$tags_menu_item|default:"Tags"}</a>
        {/if}
        <hr class="menu-separator">
        <a href="/logout">{$logout_menu_item|default:"Logout"}</a>
    {else}
        <a href="/login">{$login_menu_item|default:"Login / Register"}</a>
    {/if}
    <form action="/search" method="get" class="search-form">
        <input type="text" name="q"
            value="{$query|default:''|escape:'html'}"
            placeholder="{$search_placeholder|default:"search"|escape:'html'}..."
        />
        <button type="submit" title="{$search_submit|default:"search"|escape}" aria-label="{$search_submit|default:"search"|escape}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><line x1="15.5" y1="15.5" x2="21" y2="21"/></svg></button>
    </form>
</div>

{block name=main}{/block}

<footer id="footer">
    <div class="footerbox">
        <div id="footerhead">{$footer_title|default:"More about Vici.org"}{if $show_footer_arrow|default:false}<span id="footer-arrow">↓</span>{/if}</div>
        <div class="footercontent">
            <div class="footerline">
                <a href="/additions" class="flex items-center gap-2">{$footer_new|default:"Recently added"}</a>
                <a href="/changes" class="flex items-center gap-2">{$footer_changed|default:"Recently changed"}</a>
                <a href="/about" class="flex items-center gap-2">{$footer_about|default:"About Vici.org"}</a>
                <a href="/privacy" class="flex items-center gap-2">{$footer_privacy|default:"Privacy"}</a>
                <a href="/contact" class="flex items-center gap-2">{$footer_contact|default:"Contact"}</a>
            </div>
            <div class="footerline">
                <a href="https://github.com/renevoorburg/vici.org" class="footer-logolink">
                    <img src="https://github.githubassets.com/images/modules/logos_page/GitHub-Mark.png"
                         class="footer-logo" alt="GitHub" />
                    GitHub
                </a>
                <a href="https://archaeo.social/@vici" class="footer-logolink">
                    <img src="https://joinmastodon.org/logos/logo-purple.svg" class="footer-logo" alt="Mastodon" />
                    Mastodon
                </a>
                <a href="https://livius.org" class="footer-logolink">
                    <img src="https://www.livius.org/favicon.ico" class="footer-logo" alt="Livius" />
                    Livius.org
                </a>
            </div>
            <div class="languageselector space-x-4">
                {foreach $language_urls as $l}
                <a href="{$l.url|escape:'html'}">{$l.code|escape}</a>
                {/foreach}
            </div>
        </div>
    </div>
</footer>

{include file="include/javascript_globals.tpl"}

<script>
    function toggleMobileMenu() {
        const menu = document.getElementById('mobile-menu');
        if (menu.style.display === 'none' || menu.style.display === '') {
            menu.style.display = 'flex';
        } else {
            menu.style.display = 'none';
        }
    }
    const menuButton = document.getElementById('menu-button');
    menuButton.addEventListener('click', toggleMobileMenu);

    // the button without a search term just opens the search page
    document.querySelectorAll('.search-form').forEach(form => form.addEventListener('submit', event => {
        if (form.elements.q.value.trim() === '') {
            event.preventDefault();
            window.location.href = '/search';
        }
    }));

    const siteSubtitle = document.querySelector('header .subtitle');
    const mainMenu = document.getElementById('main-menu');
    let subtitleFrame = null;

    function updateSubtitleFit() {
        if (!siteSubtitle) return;
        const controls = mainMenu && getComputedStyle(mainMenu).display !== 'none' ? mainMenu : menuButton;
        if (!controls) return;

        siteSubtitle.classList.remove('subtitle--full');
        const controlsLeft = controls.getBoundingClientRect().left;
        siteSubtitle.classList.add('subtitle--full');
        const subtitleRight = siteSubtitle.getBoundingClientRect().right;
        siteSubtitle.classList.toggle('subtitle--full', subtitleRight <= controlsLeft - 8);
    }

    function queueSubtitleFit() {
        if (subtitleFrame !== null) cancelAnimationFrame(subtitleFrame);
        subtitleFrame = requestAnimationFrame(updateSubtitleFit);
    }

    updateSubtitleFit();
    window.addEventListener('resize', queueSubtitleFit);

    const userMenuButton = document.getElementById('user-menu-button');
    if (userMenuButton) {
        const dropdown = userMenuButton.nextElementSibling;
        userMenuButton.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = dropdown.classList.toggle('open');
            userMenuButton.setAttribute('aria-expanded', open);
        });
        document.addEventListener('click', () => dropdown.classList.remove('open'));
    }
</script>
<script>
    let isAtFooter = false;

    function toggleFooter() {
        const footer = document.getElementById('footer');
        const footerArrow = document.getElementById('footer-arrow');

        if (isAtFooter) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
            if (footerArrow) {
                footerArrow.textContent = '↓';
            }
            isAtFooter = false;
        } else {
            footer.scrollIntoView({ behavior: 'smooth' });
            if (footerArrow) {
                footerArrow.textContent = '↑';
            }
            isAtFooter = true;
        }
    }
    document.getElementById('footerhead').addEventListener('click', toggleFooter);
</script>
{block name=footerscripts}{/block}
</body>
</html>