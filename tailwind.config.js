/** @type {import('tailwindcss').Config} */
module.exports = {
  darkMode: 'class',
  content: [
    './*.php',
    './admin/**/*.php',
    './lecturer/**/*.php',
    './student/**/*.php',
    './includes/**/*.php',
    './assets/js/**/*.js'
  ],
  theme: {
    extend: {
      colors: {
        navy: {
          DEFAULT: '#101D35',
          deep: '#0B1425',
          secondary: '#263B60',
          surface: '#172743',
          border: '#34445D',
          light: '#D2DCEC'
        },
        brand: {
          success: '#16A34A',
          error: '#DC2626',
          warning: '#D97706'
        }
      },
      fontFamily: {
        sans: ['Inter', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif']
      },
      boxShadow: {
        card: '0 1px 3px rgba(16, 29, 53, 0.06), 0 1px 2px rgba(16, 29, 53, 0.04)',
        elevated: '0 10px 28px rgba(16, 29, 53, 0.12)'
      }
    }
  },
  plugins: []
};
