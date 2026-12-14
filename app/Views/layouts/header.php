<?php
declare(strict_types=1);

$title = isset($pageTitle) ? e($pageTitle) . ' | DOTO' : 'DOTO - Next Action & Continuity OS';
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <!-- Viewport Lock: Prevents accidental mobile browser zooming while tapping rapidly -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    
    <!-- PWA & Mobile Standalone Tags -->
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="DOTO">
    <meta name="theme-color" content="#f4f4f5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#111113" media="(prefers-color-scheme: dark)">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="assets/icon.svg?v=2">
    <link rel="apple-touch-icon" sizes="192x192" href="assets/icon-192.png?v=2">

    <title><?= $title ?></title>
    
    <!-- Google Fonts: Plus Jakarta Sans & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    },
                    boxShadow: {
                        '2xs': '0 1px 2px 0 rgba(0, 0, 0, 0.03)',
                        'subtle': '0 1px 3px 0 rgba(0, 0, 0, 0.04), 0 1px 2px 0 rgba(0, 0, 0, 0.02)',
                        'card': '0 2px 14px 0 rgba(0, 0, 0, 0.03)',
                        'card-dark': '0 2px 16px 0 rgba(0, 0, 0, 0.25)',
                        'toast': '0 10px 30px -5px rgba(0, 0, 0, 0.15), 0 4px 10px -2px rgba(0, 0, 0, 0.08)',
                    },
                    colors: {
                        app: {
                            bg: '#f4f4f5',
                            card: '#ffffff',
                            inset: '#ececed',
                            darkbg: '#111113',
                            darkcard: '#18181b',
                            darkinset: '#222225',
                        }
                    }
                }
            }
        };
    </script>

    <!-- Theme Initialization (prevents flash of unstyled theme) -->
    <script>
        (function() {
            try {
                const storedTheme = localStorage.getItem('doto_theme');
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (storedTheme === 'dark' || (!storedTheme && prefersDark)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {}
        })();
    </script>

    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
        window.DOTO_CSRF_TOKEN = <?= json_encode(function_exists('csrfToken') ? csrfToken() : '') ?>;
    </script>

    <style>
        * {
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }

        html, body {
            overscroll-behavior-y: contain;
        }

        .safe-top {
            padding-top: env(safe-area-inset-top, 0px);
        }

        .safe-bottom {
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }

        @keyframes slideUpSheet {
            from { transform: translateY(100%); opacity: 0.7; }
            to { transform: translateY(0); opacity: 1; }
        }
        @media (max-width: 639px) {
            .mobile-sheet {
                animation: slideUpSheet 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            }
        }

        /* Clean Tactile Scrollbar (Pure Neutral Grayscale) */
        ::-webkit-scrollbar {
            width: 4px;
            height: 4px;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background: #d4d4d8;
            border-radius: 9999px;
        }
        .dark ::-webkit-scrollbar-thumb {
            background: #27272a;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #a1a1aa;
        }

        /* Clean Solid Neutral Minimalist Background */
        body {
            background-color: #f4f4f5;
            background-image: none;
        }
        .dark body, html.dark body {
            background-color: #111113 !important;
            background-image: none !important;
        }
    </style>
</head>
<body class="h-full text-zinc-800 dark:text-zinc-200 font-sans antialiased selection:bg-zinc-200 dark:selection:bg-zinc-800 selection:text-zinc-900 dark:selection:text-zinc-100 text-xs sm:text-[13px]">
