const isNode = typeof module !== 'undefined' && module.exports;
const path = isNode ? require('path') : null;
const rootDir = isNode ? path.resolve(__dirname, '../../') : '.';

/** @type {import('tailwindcss').Config} */
const config = {
  content: isNode
    ? [
        path.join(rootDir, '*.php'),
        path.join(rootDir, 'pages/*.php'),
        path.join(rootDir, 'pages/**/*.php'),
        path.join(rootDir, 'includes/**/*.php'),
        path.join(rootDir, 'auth/**/*.php'),
        path.join(rootDir, 'assets/**/*.js'),
        path.join(rootDir, 'koneksi/**/*.php')
      ]
    : [],
  safelist: [
    'bg-yellow-500/10', 'text-yellow-400', 'border-yellow-500/20',
    'bg-green-500/10', 'text-green-500', 'border-green-500/20',
    'bg-red-500/10', 'text-red-500', 'border-red-500/20',
    'bg-red-950/80', 'border-red-500/30', 'text-red-400',
    'bg-red-600/90', 'border-red-400/50', 'text-white',
    'bg-green-950/80', 'border-green-500/30', 'text-green-400',
    'grid-cols-1', 'sm:grid-cols-2', 'md:grid-cols-2', 'md:grid-cols-3',
    'lg:grid-cols-3', 'lg:grid-cols-4', 'col-span-full',
    'sm:col-span-2', 'md:col-span-1', 'lg:col-span-1', 'lg:col-span-2', 'lg:col-span-3',
    'bg-brand-primary', 'text-brand-primary', 'border-brand-primary',
    'text-brand-muted', 'bg-brand-primary/10', 'bg-brand-primary/20',
    'border-brand-primary/20', 'border-brand-primary/25', 'border-brand-primary/30',
    'hover:bg-brand-primary', 'hover:text-brand-primary'
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          primary: '#dc2626',
          muted: '#9ca3af',
          dark: '#0F0F11',
          card: '#16161a'
        }
      }
    }
  },
  plugins: []
};

// Untuk Tailwind CLI / Node
if (isNode) {
  module.exports = config;
}

// Untuk CDN browser (<script src="../assets/js/tailwind.config.js"></script>)
if (typeof window !== 'undefined') {
  window.tailwind = window.tailwind || {};
  window.tailwind.config = config;
}