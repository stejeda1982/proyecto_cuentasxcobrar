<!DOCTYPE html>
<html lang="es" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Gestión de Cuentas por Cobrar</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    <style>
        :root {
            --primary: #1e40af;
            --primary-dark: #1e3a8a;
            --success: #059669;
            --warning: #d97706;
            --danger: #dc2626;
            --info: #0891b2;
            --light: #f8f9fa;
            --dark: #1e293b;
            --secondary: #64748b;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --background: #0f172a;
                --foreground: #f8fafc;
            }
        }
    </style>
</head>
<body class="bg-gray-50 min-h-font-sans antialiased">

<!-- Sidebar Lateral (visible en md:) -->
<sidebar class="fixed left-0 top-0 h-full w-64 bg-dark text-white border-r border-gray-800 transform -translate-x-full md:translate-x-0 transition-transform duration-300 z-40">
    @include('layouts._menu-lateral')
</sidebar>

<!-- Header Superior (visible en móviles) -->
<header class="md:hidden bg-white border-b border-gray-200 sticky top-0 z-50">
    <div class="max-w-7xl mx-auto px-4">
        <div class="flex items-center justify-between h-16">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-primary flex items-center justify-center">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v6l4 2"></path>
                    </svg>
                </div>
                <span class="text-xl font-bold text-dark">SGCXC</span>
            </div>
            <div class="hidden sm:flex items-center gap-6">
                <a href="/panel" class="text-sm font-medium text-gray-600 hover:text-primary transition">Panel</a>
                <a href="/kpis" class="text-sm font-medium text-gray-600 hover:text-primary transition">KPIs</a>
                <a href="/reportes" class="text-sm font-medium text-gray-600 hover:text-primary transition">Reportes</a>
            </div>
            <div class="flex items-center gap-2">
                <a href="/login" class="text-xs font-medium text-gray-500 hover:text-primary transition">Login</a>
                <span class="text-xs text-gray-500">|</span>
                <button onclick="cerrarSesion()" class="text-xs font-medium text-red-600 hover:text-red-500 transition">
                    Cerrar sesión
                </button>
            </div>
        </div>
    </div>
</header>

<!-- Main Content -->
<main class="pt-20 max-w-7xl mx-auto p-4 md:ml-64">
    <!-- Flash messages -->
    @if (session('status'))
    <div class="fixed top-4 right-4 z-50">
        <div class="bg-green-500 text-white px-6 py-3 rounded-lg shadow-md animate-slide-in">
            {{ session('status') }}
        </div>
    </div>
    @endif

    @if (session('error'))
    <div class="fixed top-4 right-4 z-50">
        <div class="bg-red-500 text-white px-6 py-3 rounded-lg shadow-md animate-slide-in">
            {{ session('error') }}
        </div>
    </div>
    @endif
</main>

<!-- Footer -->
<footer class="bg-white border-t border-gray-200 mt-12">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <div class="flex flex-col sm:flex-row justify-between items-center text-sm text-gray-500">
            <span>Sistema de Gestión de Cuentas por Cobrar</span>
            <span>Fase 0 - Base del Sistema</span>
        </div>
    </div>
</footer>

<script>
    // Función para cerrar sesión
    function cerrarSesion() {
        if (confirm('¿Desea cerrar la sesión?')) {
            window.location.href = '/logout';
        }
    }

    // Animación para mensajes flash
    document.addEventListener('DOMContentLoaded', function() {
        const mensajes = document.querySelectorAll('.animate-slide-in');
        mensajes.forEach((msg, index) => {
            setTimeout(() => {
                msg.style.opacity = '0';
                msg.style.transition = 'opacity 0.5s';
                setTimeout(() => msg.remove(), 500);
            }, index * 200);
        });
    });
</script>