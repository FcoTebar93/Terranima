/** Días máximos para pedir o programar una cita. */
export const HORIZONTE_CITAS_DIAS = 30;

export function fechaLocalIso(d = new Date()): string {
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, "0");
  const day = String(d.getDate()).padStart(2, "0");
  return `${y}-${m}-${day}`;
}

export function sumarDiasIso(iso: string, days: number): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
  const base = match
    ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
    : new Date();
  base.setDate(base.getDate() + days);
  return fechaLocalIso(base);
}

export function citaDentroDeHorizonte(fecha: string, hoy: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) return false;
  return fecha >= hoy && fecha <= sumarDiasIso(hoy, HORIZONTE_CITAS_DIAS);
}

/** Deja solo el número, aunque el texto ya trajera «kg». */
export function pesoNumero(value: string): string {
  return value.replace(/\s*kg\.?/gi, "").trim();
}

/** Muestra el peso con unidad. Un valor vacío se queda vacío. */
export function formatPeso(value: string): string {
  const n = pesoNumero(value);
  if (!n || n === "—") return n || "";
  return `${n} kg`;
}
