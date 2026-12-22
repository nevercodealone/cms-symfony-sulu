/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./assets/**/*.js",
    "./templates/**/*.html.twig",
    "./templates/pages/**/*.html.twig",
    "./templates/includes/tailwind/blocks/*.html.twig",
    "./node_modules/flowbite/**/*.js"
  ],
  theme: {
    extend: {

      colors: {
        'nca': '#166534',  // green-800
        // Excerpt-hero design system (Stitch). borderRadius from the same
        // system is NOT ported: it would override Tailwind's defaults
        // (rounded, rounded-lg, ...) on the whole site. Hero markup uses
        // arbitrary values (rounded-[6px], rounded-[12px], ...) instead.
        'accent': '#15803D',
        'success': '#15803D',
        'warning': '#B45309',
        'error': '#BA1A1A',
        'light-primary': '#15803D',
        'light-on-primary': '#FFFFFF',
        'light-primary-container': '#DCFCE7',
        'light-on-primary-container': '#14532D',
        'light-secondary': '#166534',
        'light-on-secondary': '#FFFFFF',
        'light-secondary-container': '#F0FDF4',
        'light-on-secondary-container': '#14532D',
        'light-background': '#FFFFFF',
        'light-on-background': '#0F172A',
        'light-surface': '#FFFFFF',
        'light-surface-container-low': '#F8FAFC',
        'light-surface-container': '#F1F5F9',
        'light-surface-container-high': '#E2E8F0',
        'light-on-surface': '#0F172A',
        'light-on-surface-variant': '#334155',
        'light-outline': '#64748B',
        'light-outline-variant': '#E2E8F0',
        'light-inverse-surface': '#0F172A',
        'light-inverse-on-surface': '#F8FAFC',
        'dark-primary': '#4ADE80',
        'dark-on-primary': '#052E16',
        'dark-primary-container': '#166534',
        'dark-on-primary-container': '#DCFCE7',
        'dark-secondary': '#86EFAC',
        'dark-on-secondary': '#052E16',
        'dark-secondary-container': '#14532D',
        'dark-on-secondary-container': '#DCFCE7',
        'dark-background': '#0B131E',
        'dark-on-background': '#F8FAFC',
        'dark-surface': '#0B131E',
        'dark-surface-container-low': '#111A29',
        'dark-surface-container': '#1E293B',
        'dark-surface-container-high': '#334155',
        'dark-on-surface': '#F8FAFC',
        'dark-on-surface-variant': '#CBD5E1',
        'dark-outline': '#94A3B8',
        'dark-outline-variant': '#334155',
        'dark-inverse-surface': '#F8FAFC',
        'dark-inverse-on-surface': '#0F172A',
      },
      fontSize: {
        xl: ['1.25rem', '1.5'],
        sm: ['0.875rem', '1.5'],
        'display-lg': ['48px', { lineHeight: '56px', letterSpacing: '-0.75px', fontWeight: '700' }],
        'display-lg-mobile': ['32px', { lineHeight: '38px', letterSpacing: '-0.5px', fontWeight: '700' }],
        'headline-lg': ['36px', { lineHeight: '44px', letterSpacing: '-0.5px', fontWeight: '700' }],
        'headline-lg-mobile': ['28px', { lineHeight: '34px', letterSpacing: '-0.25px', fontWeight: '700' }],
        'headline-md': ['24px', { lineHeight: '32px', letterSpacing: '-0.25px', fontWeight: '700' }],
        'title-lg': ['20px', { lineHeight: '28px', letterSpacing: '0px', fontWeight: '600' }],
        'title-md': ['16px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
        'body-lg': ['18px', { lineHeight: '28px', letterSpacing: '0px', fontWeight: '400' }],
        'body-md': ['16px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '400' }],
        'body-sm': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
        'label-lg': ['15px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
        'label-md': ['13px', { lineHeight: '18px', letterSpacing: '0.1px', fontWeight: '600' }],
        'label-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '500' }],
      },
      spacing: {
        'gutter-xs': '4px',
        'gutter-sm': '8px',
        'gutter-md': '16px',
        'gutter-lg': '24px',
        'gutter-xl': '32px',
        'section': '64px',
        'page-margin': '24px',
      },
      fontFamily: {
        'display': ['"Red Hat Text"', 'sans-serif'],
        'headline': ['"Red Hat Text"', 'sans-serif'],
        'title': ['"Instrument Sans"', 'sans-serif'],
        'body': ['"Instrument Sans"', 'sans-serif'],
        'label': ['"Instrument Sans"', 'sans-serif'],
      },
      transitionDuration: {
        'state-change': '120ms',
        'surface-enter': '220ms',
        'surface-exit': '150ms',
      },
      transitionDelay: {
        'state-change': '0ms',
        'surface-enter': '0ms',
        'surface-exit': '0ms',
      },
      transitionTimingFunction: {
        'state-change': 'ease-out',
        'surface-enter': 'cubic-bezier(0.2, 0, 0, 1)',
        'surface-exit': 'cubic-bezier(0.3, 0, 1, 1)',
      },
      listStyleType: {
        none: "none",
        disc: "disc",
        decimal: "decimal",
        square: "square",
        roman: "upper-roman",
      }
    },
  },
  plugins: [
    require('@tailwindcss/aspect-ratio'),
    require('flowbite/plugin'),
    function({ addBase, theme }) {
      addBase({
        'ul': {
          listStyleType: theme('listStyleType.disc'),
          paddingLeft: theme('spacing.6'),
        },
        'ol': {
          listStyleType: theme('listStyleType.decimal'),
          paddingLeft: theme('spacing.6'),
        },
        'ul ul, ol ul': {
          listStyleType: theme('listStyleType.circle'),
          marginTop: theme('spacing.1'),
          marginBottom: theme('spacing.1'),
        },
        'ol ol, ul ol': {
          listStyleType: theme('listStyleType.decimal'),
          marginTop: theme('spacing.1'),
          marginBottom: theme('spacing.1'),
        },
        'li': {
          marginTop: theme('spacing.1'),
          marginBottom: theme('spacing.1'),
        }
      })
    },
  ]
}
