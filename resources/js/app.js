import './bootstrap';
import './track';
import './swap-tabs';
import './local-time';
import './components';
import './pickers';
import './blog-post';
import './social-icons';
import './mobile-menu';
import './review-modal';
import './search-modal';
import './section-nav-icons';

// Yılbaşı süsü yalnızca açıkken (sayfada #xmasSky varsa) ayrı parça olarak iner
if (document.getElementById('xmasSky')) import('./xmas');

// Alpine paketle birlikte gelir (eskiden ayrı bir CDN'den iniyordu: telefonda ek bağlantı ve gecikme)
import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.start();
import './webmcp';
