/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: ['./index.html', './src/**/*.{js,jsx,ts,tsx}'],
  theme: {
    extend: {
      colors: {
        primary: {
          DEFAULT: '#6366F1',
          dark: '#4338CA',
          50: '#EEF2FF',
          100: '#E0E7FF',
          200: '#C7D2FE',
          500: '#6366F1',
          600: '#4F46E5',
          700: '#4338CA',
        },
        surface: '#FFFFFF',
        canvas: '#F8FAFC',
        ink: '#0F172A',
        muted: '#64748B',
        success: '#16A34A',
        danger: '#DC2626',
        warning: '#D97706',
        border: '#E2E8F0',
      },
      fontFamily: {
        sans: ['Inter', 'Hind Siliguri', 'Noto Sans Bengali', 'system-ui', 'sans-serif'],
        bengali: ['Hind Siliguri', 'Noto Sans Bengali', 'Inter', 'sans-serif'],
      },
    },
  },
  plugins: [],
};
