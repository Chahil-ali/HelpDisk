// Entry point loaded on every page by importmap('app')
import './stimulus_bootstrap.js';
import '@fontsource-variable/instrument-sans/index.css';
import './styles/app.css';

// Turbo can "morph" a frame: it only changes what is different. Chart.js and the radar
// write their size on the <canvas>, so those attributes must not be reset by the morph.
document.addEventListener('turbo:before-morph-attribute', (event) => {
    if (event.target.tagName === 'CANVAS' && ['width', 'height', 'style'].includes(event.detail.attributeName)) {
        event.preventDefault();
    }
});

// The 3D scene is built by JavaScript: the morph must leave it alone.
document.addEventListener('turbo:before-morph-element', (event) => {
    if (event.target.hasAttribute?.('data-keep-on-morph')) event.preventDefault();
});
