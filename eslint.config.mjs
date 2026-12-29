import { dirname } from "path";
import { fileURLToPath } from "url";
import { FlatCompat } from "@eslint/eslintrc";

const __filename = fileURLToPath(import.meta.url);
const __dirname = dirname(__filename);

const compat = new FlatCompat({
  baseDirectory: __dirname,
});

const eslintConfig = [
  // Librerías de terceros ya minificadas (MapLibre, pmtiles) servidas desde nuestro dominio: no se lintan.
  { ignores: ["wordpress/**/assets/**/vendor/**"] },
  ...compat.extends("next/core-web-vitals", "next/typescript"),
  // Código capturado de producción (Core 3.16.1): se conserva tal cual, igual que assets/pv.
  {
    files: ["wordpress/casa-viva-dropship-core/assets/gestora-app-v2.js"],
    rules: { "@typescript-eslint/no-this-alias": "off" },
  },
];

export default eslintConfig;
