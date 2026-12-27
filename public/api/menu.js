const toggle = document.querySelector('.site-menu button');
const links = document.getElementById('site-links');
toggle.hidden = false;
toggle.addEventListener('click', () => {
    const expanded = toggle.getAttribute('aria-expanded') === 'true';
    toggle.setAttribute('aria-expanded', String(!expanded));
    links.classList.toggle('expanded', !expanded);
});
