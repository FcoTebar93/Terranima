import { formatPeso, pesoNumero, citaDentroDeHorizonte, sumarDiasIso } from "./format.ts";

const checks = [];
function check(ok, label) {
  checks.push(ok);
  console.log(ok ? `ok ${label}` : `error: ${label}`);
}

check(pesoNumero("4,2 kg") === "4,2", "el número no duplica kg");
check(formatPeso("4,2") === "4,2 kg", "el peso se muestra con kg");
check(formatPeso("4,2 kg") === "4,2 kg", "un peso que ya trae kg no se duplica");
check(formatPeso("") === "", "un peso vacío se queda vacío");
check(citaDentroDeHorizonte("2026-12-15", "2026-11-30"), "una cita dentro de 30 días entra");
check(!citaDentroDeHorizonte(sumarDiasIso("2026-11-30", 31), "2026-11-30"), "el día 31 queda fuera");

if (checks.some((ok) => !ok)) process.exit(1);
console.log("done");
