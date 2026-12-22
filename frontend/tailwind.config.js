/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: ['./index.html', './src/**/*.{js,jsx,ts,tsx}'],
  theme: {
    extend: {
      colors: {
        // Thuhashop.com (EdGenie) Brand Crimson Palette
        primary: {
          DEFAULT: '#E81140',
          dark: '#C70D36',
          50: '#FFF1F4',
          100: '#FFE0E7',
          200: '#FFC5D3',
          300: '#FF98B2',
          400: '#FF5D88',
          500: '#E81140',
          600: '#E81140',
          700: '#C70D36',
          800: '#A30B2D',
          900: '#850D29',
          950: '#4C0414',
        },
        obsidian: {
          50: '#F4F5F7',
          100: '#E9EBF0',
          200: '#D2D6E0',
          300: '#A6ADC0',
          400: '#8B93A9',
          500: '#4A5464',
          600: '#262B3B',
          700: '#171B26',
          800: '#10131C',
          900: '#0C0E14',
          950: '#050609',
        },
        surface: '#FFFFFF',
        canvas: '#F4F5F7',
        ink: '#0C0E14',
        muted: '#4A5464',
        success: '#16A34A',
        danger: '#E81140',
        warning: '#D97706',
        border: '#D2D6E0',
      },
      fontFamily: {
        sans: ['Poppins', 'Hind Siliguri', 'Noto Sans Bengali', 'system-ui', 'sans-serif'],
        bengali: ['Hind Siliguri', 'Poppins', 'Noto Sans Bengali', 'sans-serif'],
      },
      boxShadow: {
        brand: '0 8px 24px -6px rgba(232, 17, 64, 0.35)',
        'brand-sm': '0 4px 12px -2px rgba(232, 17, 64, 0.25)',
      },
    },
  },
  plugins: [],
};
