import fs from "node:fs";const php=fs.readFileSync("wordpress/casa-viva-dropship-core/includes/class-cvd-shipping-rates.php","utf8");const plugin=fs.readFileSync("wordpress/casa-viva-dropship-core/includes/class-cvd-plugin.php","utf8");for(const item of ["/shipping/quote","self::quote(","official","referenceCup","casa_viva_shipping_quote","tarifas-mensajeria"]){if(!php.includes(item)&&!plugin.includes(item))throw new Error(`Falta contrato de tarifa: ${item}`)}const js=fs.readFileSync("wordpress/casa-viva-dropship-core/assets/shipping-quote.js","utf8");if(/NEXO|estimatePrice|Math\.random/.test(js))throw new Error("La tarifa no puede originarse en IA o cálculo cliente");console.log("OK: cotizador móvil usa exclusivamente tarifas Casa Viva.");

for(const required of ["DATA_VERSION_OPTION","2026-09-23-v3","update_option( self::OPTION, $rates","update_option( self::DATA_VERSION_OPTION, self::VERSION"]){if(!php.includes(required))throw new Error(`Falta sincronización versionada de tarifas: ${required}`)}
// Tarifas vigentes en producción (Core 3.16.1, tarifas-1612 y usd-1712).
const csv=fs.readFileSync("wordpress/casa-viva-dropship-core/data/shipping-rates.csv","utf8");for(const required of ["Regla,Casablanca,5250","Boyeros,Bejucal,29400","Boyeros,Embil,3300","Cerro,,2200"]){if(!csv.includes(required))throw new Error(`Tarifa unificada ausente: ${required}`)}
console.log("OK: matriz unificada y sincronización versionada verificadas.");

// Desde tarifas-1612 Casablanca aparece en Regla y en Habana del Este: ambas filas deben cobrar lo mismo.
const fee=(prefix)=>{const rows=csv.split(/\r?\n/).filter(r=>r.startsWith(prefix));if(rows.length!==1)throw new Error(`Se esperaba una sola fila ${prefix}`);return rows[0].slice(prefix.length).split(",")[0]};
if(fee("Regla,Casablanca,")!=="5250")throw new Error("Casablanca debe costar 5250 CUP en Regla");
if(fee("Habana del Este,Casa Blanca,")!==fee("Regla,Casablanca,"))throw new Error("Casa Blanca debe costar lo mismo en Habana del Este y en Regla");
console.log("OK: Casablanca cuesta 5250 CUP en Regla y en Habana del Este.");
