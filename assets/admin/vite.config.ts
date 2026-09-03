import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import fs from 'node:fs';
import path from 'node:path';

// `classNamesPrefix` misses the `--mantine-*` variables, `data-mantine-*` attributes
// and static utility classes. Both emitted files are rewritten together so the CSS
// that defines a name and the JS that produces it agree.
function renameMantineNamespace() {
  return {
    name: 'kelune-rename-mantine-namespace',
    // closeBundle, not generateBundle: the stylesheet is not in the bundle object yet.
    closeBundle() {
      const dir = path.resolve(__dirname, 'dist');
      for (const name of ['kelune-smtp-admin.js', 'kelune-smtp-admin.css']) {
        const file = path.join(dir, name);
        if (!fs.existsSync(file)) {
          continue;
        }
        const text = fs.readFileSync(file, 'utf8');
        // replace() never revisits what it wrote, so this cannot compound.
        fs.writeFileSync(file, text.replace(/mantine-/g, 'kelune-smtp-mantine-'));
      }
    },
  };
}

// emptyOutDir wipes dist/, so re-create the directory-listing guard after build.
function keepIndexPhp() {
  return {
    name: 'kelune-keep-index-php',
    closeBundle() {
      fs.writeFileSync(path.resolve(__dirname, 'dist/index.php'), '<?php\n// Silence is golden.\n');
    },
  };
}

export default defineConfig({
  plugins: [react(), renameMantineNamespace(), keepIndexPhp()],
  define: {
    'process.env.NODE_ENV': JSON.stringify('production'),
  },
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    cssCodeSplit: false,
    sourcemap: false,
    lib: {
      entry: path.resolve(__dirname, 'src/main.tsx'),
      name: 'KeluneSmtpAdmin',
      formats: ['iife'],
      fileName: () => 'kelune-smtp-admin.js',
    },
    rollupOptions: {
      external: ['react', 'react-dom', 'react/jsx-runtime', '@wordpress/i18n'],
      output: {
        globals: {
          react: 'React',
          'react-dom': 'ReactDOM',
          'react/jsx-runtime': 'ReactJSXRuntime',
          '@wordpress/i18n': 'wp.i18n',
        },
        assetFileNames: 'kelune-smtp-admin.[ext]',
        inlineDynamicImports: true,
      },
    },
  },
});
