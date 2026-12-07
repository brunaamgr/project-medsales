import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';

// Acompanhamento copiado da produção (ADR 0013): as telas React importam como no Next.
// "@/" é a pasta copiada; next/* e o Supabase viram adaptadores do SaaS.
const acomp = (caminho) => fileURLToPath(new URL(`./resources/acompanhamento/${caminho}`, import.meta.url));

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/acompanhamento/entrada.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: [
            { find: /^@\//, replacement: `${acomp('src')}/` },
            { find: /^next\/link$/, replacement: acomp('adaptadores/link.tsx') },
            { find: /^next\/navigation$/, replacement: acomp('adaptadores/navigation.ts') },
            { find: /^next\/image$/, replacement: acomp('adaptadores/image.tsx') },
            { find: /^@supabase\/supabase-js$/, replacement: acomp('adaptadores/supabase.ts') },
        ],
    },
    server: {
        watch: { ignored: ['**/storage/framework/views/**'] },
    },
});
