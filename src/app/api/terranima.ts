import {
  clearPortalToken,
  getPortalToken,
  getWpConfig,
  setPortalToken,
  setWpNonce,
} from "../wpConfig";
import type { AppUser } from "../components/LoginPage";
import { roleFromTipo, TipoUsuario, Especialidad } from "../brand";
import type { CitaDemo } from "../demoData";

export class TerranimaApiError extends Error {
  status: number;
  code: string;

  constructor(message: string, status: number, code = "") {
    super(message);
    this.status = status;
    this.code = code;
  }
}

interface ApiUserPayload {
  id?: number;
  name: string;
  email: string;
  tipo: TipoUsuario;
  role?: "tutor" | "profesional";
  numeroSocio: string;
  direccion: string;
  especialidad?: Especialidad | string | null;
  nonce?: string;
  portalToken?: string;
  dogcafeGrupoId?: string;
  dogcafeGrupoNombre?: string;
  dogcafePendienteAsignacion?: boolean;
}

export type ApiCita = CitaDemo & {
  especialidad?: string;
  familiaUserId?: number;
  direccion?: string;
  fechaPropuesta?: string | null;
  horaPropuesta?: string | null;
  dogcafeSesionId?: number;
  dogcafeGrupoId?: string;
};

function toAppUser(payload: ApiUserPayload): AppUser {
  if (payload.nonce) {
    setWpNonce(payload.nonce);
  }
  if (payload.portalToken) {
    setPortalToken(payload.portalToken);
  }

  return {
    id: payload.id,
    name: payload.name,
    email: payload.email,
    tipo: payload.tipo,
    role: payload.role ?? roleFromTipo(payload.tipo),
    numeroSocio: payload.numeroSocio ?? "",
    direccion: payload.direccion ?? "",
    especialidad: (payload.especialidad ?? undefined) as Especialidad | undefined,
    dogcafeGrupoId: payload.dogcafeGrupoId,
    dogcafeGrupoNombre: payload.dogcafeGrupoNombre,
    dogcafePendienteAsignacion: payload.dogcafePendienteAsignacion,
  };
}

async function apiFetch<T>(path: string, init: RequestInit = {}): Promise<T> {
  const config = getWpConfig();
  if (!config) {
    throw new TerranimaApiError("Configuración WordPress no disponible.", 0);
  }

  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");
  headers.set("X-WP-Nonce", config.nonce);
  const portalToken = getPortalToken();
  if (portalToken) {
    headers.set("X-Terranima-Portal", portalToken);
  }
  const isFormData = typeof FormData !== "undefined" && init.body instanceof FormData;
  if (init.body && !isFormData && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }

  const response = await fetch(`${config.restUrl}${path}`, {
    ...init,
    headers,
    credentials: "same-origin",
  });

  let data: unknown = {};
  try {
    data = await response.json();
  } catch {
    data = {};
  }

  if (!response.ok) {
    const obj = data as { message?: string; code?: string };
    const code = obj.code ? String(obj.code) : "";
    const raw = obj.message ? String(obj.message) : "";
    if (code === "terranima_not_logged_in" || response.status === 401) {
      clearPortalToken();
    }
    const message =
      code === "rest_cookie_invalid_nonce" || /cookie check/i.test(raw)
        ? "La sesión ha caducado. Vuelve a iniciar sesión."
        : (raw || "Error de comunicación con el servidor.");
    throw new TerranimaApiError(message, response.status, code);
  }

  return data as T;
}

export async function fetchMe(): Promise<AppUser> {
  const data = await apiFetch<ApiUserPayload>("/me");
  return toAppUser(data);
}

export async function login(email: string, password: string): Promise<AppUser> {
  const data = await apiFetch<ApiUserPayload>("/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
  return toAppUser(data);
}

export async function logout(): Promise<void> {
  try {
    await apiFetch<{ success: boolean }>("/logout", { method: "POST" });
  } finally {
    clearPortalToken();
  }
}

export async function fetchCitas(): Promise<ApiCita[]> {
  return apiFetch<ApiCita[]>("/citas");
}

export type DogcafeFamiliaResumen = {
  id: number;
  nombre: string;
};

export type DogcafeGrupo = {
  id: string;
  nombre: string;
  nota?: string;
  etiqueta: string;
  familias?: DogcafeFamiliaResumen[];
  ocupacion?: number;
  ocupacionLabel?: string;
  lleno?: boolean;
};

export type DogcafeSesion = {
  id: number;
  grupoId: string;
  grupoNombre: string;
  fecha: string;
  hora: string;
  estado: string;
  recordatorio?: boolean;
};

export async function fetchDogcafeGrupos(): Promise<DogcafeGrupo[]> {
  return apiFetch<DogcafeGrupo[]>("/dogcafe/grupos");
}

export async function updateDogcafeGrupo(input: {
  id: string;
  nombre: string;
  nota?: string;
}): Promise<DogcafeGrupo> {
  return apiFetch<DogcafeGrupo>("/dogcafe/grupos", {
    method: "POST",
    body: JSON.stringify(input),
  });
}

/** @deprecated Usar updateDogcafeGrupo; los grupos A–J son fijos. */
export async function createDogcafeGrupo(input: {
  id?: string;
  nombre: string;
  nota?: string;
}): Promise<DogcafeGrupo> {
  return updateDogcafeGrupo({
    id: input.id ?? "a",
    nombre: input.nombre,
    nota: input.nota,
  });
}

export async function deleteDogcafeGrupo(id: string): Promise<void> {
  await apiFetch<{ success: boolean }>(`/dogcafe/grupos/${id}`, { method: "DELETE" });
}

export async function fetchDogcafeSesiones(grupoId?: string): Promise<DogcafeSesion[]> {
  const qs = grupoId ? `?grupo_id=${encodeURIComponent(grupoId)}` : "";
  return apiFetch<DogcafeSesion[]>(`/dogcafe/sesiones${qs}`);
}

export async function createDogcafeSesion(input: {
  grupoId: string;
  fecha: string;
  hora: string;
}): Promise<DogcafeSesion> {
  return apiFetch<DogcafeSesion>("/dogcafe/sesiones", {
    method: "POST",
    body: JSON.stringify({
      grupo_id: input.grupoId,
      fecha: input.fecha,
      hora: input.hora,
    }),
  });
}

export async function patchDogcafeSesion(
  id: number,
  input: { fecha: string; hora: string; reprogramar?: boolean }
): Promise<DogcafeSesion> {
  return apiFetch<DogcafeSesion>(`/dogcafe/sesiones/${id}`, {
    method: "PATCH",
    body: JSON.stringify({
      fecha: input.fecha,
      hora: input.hora,
      reprogramar: input.reprogramar ? 1 : 0,
    }),
  });
}

export async function createDogcafeSerie(input: {
  grupoId: string;
  fecha: string;
  hora: string;
  cantidad?: number;
}): Promise<DogcafeSesion[]> {
  return apiFetch<DogcafeSesion[]>("/dogcafe/sesiones/serie", {
    method: "POST",
    body: JSON.stringify({
      grupo_id: input.grupoId,
      fecha: input.fecha,
      hora: input.hora,
      cantidad: input.cantidad ?? 12,
    }),
  });
}

export async function patchFamiliaDogcafeGrupo(
  familiaUserId: number,
  grupoId: string
): Promise<{ success: boolean; grupoId: string; grupoNombre: string }> {
  return apiFetch(`/familias/${familiaUserId}/dogcafe-grupo`, {
    method: "PATCH",
    body: JSON.stringify({ grupo_id: grupoId }),
  });
}

export async function createCita(input: {
  fecha: string;
  hora: string;
  tipo: string;
  animal: string;
  notas?: string;
  familiaUserId?: number;
  soloProfesional?: boolean;
}): Promise<ApiCita> {
  return apiFetch<ApiCita>("/citas", {
    method: "POST",
    body: JSON.stringify({
      fecha: input.fecha,
      hora: input.hora,
      tipo: input.tipo,
      especialidad: input.tipo,
      animal: input.animal,
      notas: input.notas ?? "",
      familia_user_id: input.familiaUserId,
      solo_profesional: input.soloProfesional ? 1 : 0,
    }),
  });
}

export async function patchCita(
  id: string,
  patch: {
    estado?: CitaDemo["estado"];
    fecha?: string;
    hora?: string;
    confirmar?: boolean;
    accion?: "aceptar_propuesta" | "descartar_propuesta";
  }
): Promise<ApiCita> {
  return apiFetch<ApiCita>(`/citas/${id}`, {
    method: "PATCH",
    body: JSON.stringify({
      estado: patch.estado,
      fecha: patch.fecha,
      hora: patch.hora,
      confirmar: patch.confirmar ? 1 : 0,
      accion: patch.accion,
    }),
  });
}

export async function patchCitaEstado(
  id: string,
  estado: CitaDemo["estado"]
): Promise<ApiCita> {
  return patchCita(id, { estado });
}

export type ApiPlan = {
  id: string;
  titulo: string;
  subtitulo: string;
  tipo: "plan" | "bono";
  servicio?: string;
  estado: string;
  familiaUserId?: number;
  fechaInicio?: string;
  fechaFin?: string;
  sesionesTotal: number;
  sesionesUsadas: number;
  sesionesRestantes: number;
  accesoPorCaducidad?: boolean;
  progresoPct: number;
  progresoLabel: string;
  detalle: string;
};

/** null = esta cita no descuenta cupo (psicología individual). */
export function restantesParaCita(planes: ApiPlan[], tipo: string): number | null {
  if (tipo === "Psicología") return null;
  const servicio = tipo === "Grupo de desarrollo"
    ? "bono_desarrollo"
    : tipo === "Nutrición"
      ? "nutricion"
      : tipo === "Educación canina"
        ? "educacion"
        : tipo === "Dog café"
          ? "terapia_grupal"
          : "";
  if (!servicio) return 0;
  const vigente = (p: ApiPlan) => p.estado !== "inactivo" && p.estado !== "caducado";
  const disponible = (p: ApiPlan) => vigente(p) && (p.accesoPorCaducidad || p.sesionesRestantes > 0);
  if (servicio === "nutricion") {
    const plan = planes.find(p => p.servicio === "nutricion" && disponible(p));
    if (plan) return plan.accesoPorCaducidad ? 1 : plan.sesionesRestantes;
    const bono = planes.find(p => p.servicio === "bono_nutricion" && vigente(p));
    return bono ? bono.sesionesRestantes : 0;
  }
  const item = planes.find(p => p.servicio === servicio && vigente(p));
  if (!item) return 0;
  return item.accesoPorCaducidad ? 1 : item.sesionesRestantes;
}

export function textoCupo(tipo: string, restantes: number | null, planes: ApiPlan[] = []): string {
  if (restantes === null) {
    return "Cita individual de psicología: se paga aparte y no descuenta sesiones del plan ni del Dog Café.";
  }
  const servicio = tipo === "Grupo de desarrollo"
    ? "bono_desarrollo"
    : tipo === "Nutrición"
      ? "nutricion"
      : tipo === "Educación canina"
        ? "educacion"
        : tipo === "Dog café"
          ? "terapia_grupal"
          : "";
  const planActivo = planes.find(p => p.servicio === servicio && p.accesoPorCaducidad && p.estado !== "caducado" && p.estado !== "inactivo");
  if (planActivo) {
    return planActivo.fechaFin
      ? `Incluido en el Plan de Acompañamiento, vigente hasta el ${planActivo.fechaFin.split("-").reverse().join("/")}.`
      : "Incluido en el Plan de Acompañamiento mientras el plan esté activo.";
  }
  const nombre = tipo === "Grupo de desarrollo"
    ? "del bono de grupos de desarrollo"
    : tipo === "Nutrición"
      ? "de nutrición"
      : tipo === "Dog café"
        ? "de terapia de grupo (Dog Café)"
        : "de educación canina";
  if (restantes <= 0) return `No hay cupo ${nombre}. Se activa en la ficha de la familia.`;
  const unidad = restantes === 1 ? "sesión" : "sesiones";
  return `Quedan ${restantes} ${unidad} ${nombre}.`;
}

export async function fetchPlanes(familiaUserId?: number): Promise<ApiPlan[]> {
  const qs = familiaUserId ? `?familia_user_id=${familiaUserId}` : "";
  return apiFetch<ApiPlan[]>(`/planes${qs}`);
}

export type ApiDocumento = {
  id: string;
  nombre: string;
  tipo: string;
  animal: string;
  fecha: string;
  tamano: string;
  categoria: "analisis" | "vacunacion" | "radiografia" | "informe" | "receta" | "otro";
  subidoPor: "cliente" | "profesional";
  rolProfesional?: string | null;
  url?: string;
  familiaUserId?: number;
  familiaNombre?: string;
  puedeBorrar?: boolean;
};

export type ApiMensaje = {
  id: string;
  texto: string;
  autor: "cliente" | "profesional";
  autorNombre?: string;
  autorEspecialidad?: string | null;
  senderId?: number;
  mio?: boolean;
  hora: string;
  fecha: string;
  leido: boolean;
};

export type ApiChat = {
  id: string;
  nombre: string;
  especialidad?: string;
  especialidadLabel?: string;
  ambito: "familia" | "animal" | "equipo" | "dogcafe";
  kind?: "cliente" | "equipo" | "dogcafe";
  animal: string | null;
  subtitulo: string;
  familiaUserId?: number;
  familiaNombre?: string;
  tutor?: string;
  direccion?: string;
  peerUserId?: number;
  peerNombre?: string;
  peerEspecialidad?: string;
  participantes?: string[];
  noLeidos: number;
  enLinea?: boolean;
  preview?: string;
  previewAutor?: "cliente" | "profesional" | null;
  previewHora?: string;
  previewFecha?: string;
  mensajes: ApiMensaje[];
};

export type ApiAnimal = {
  id: string;
  nombre: string;
  especie: string;
  raza?: string;
  sexo?: string;
  edad?: number;
  fechaNacimiento?: string;
  color?: string;
  peso?: string;
  notasProfesional?: string;
  notasTutor?: string;
  foto?: string;
  fase?: string;
  faseLabel?: string;
  faseInicio?: string;
  faseSiguiente?: string;
  faseSiguienteLabel?: string;
  faseIndice?: number;
  faseTotal?: number;
  diarioUrl?: string;
};

export type ApiProfesionalEquipo = {
  id: number;
  nombre: string;
  especialidad: string;
  especialidadSlug?: string;
};

export type ApiFamilia = {
  id: number;
  nombre: string;
  tutor: string;
  email: string;
  direccion: string;
  numeroSocio?: string;
  animales: ApiAnimal[];
  equipo?: ApiProfesionalEquipo[];
  dogcafeGrupoId?: string;
  dogcafeGrupoNombre?: string;
};

export async function fetchDocumentos(familiaUserId?: number): Promise<ApiDocumento[]> {
  const qs = familiaUserId ? `?familia_user_id=${familiaUserId}` : "";
  return apiFetch<ApiDocumento[]>(`/documentos${qs}`);
}

export async function uploadDocumento(input: {
  file: File;
  animal?: string;
  categoria?: string;
  familiaUserId?: number;
}): Promise<ApiDocumento> {
  const form = new FormData();
  form.append("file", input.file);
  if (input.animal) form.append("animal", input.animal);
  if (input.categoria) form.append("categoria", input.categoria);
  if (input.familiaUserId) form.append("familia_user_id", String(input.familiaUserId));
  return apiFetch<ApiDocumento>("/documentos", {
    method: "POST",
    body: form,
  });
}

export async function deleteDocumento(id: string): Promise<void> {
  await apiFetch<{ success: boolean }>(`/documentos/${id}`, { method: "DELETE" });
}

export async function fetchChats(): Promise<ApiChat[]> {
  return apiFetch<ApiChat[]>("/chats");
}

export async function fetchChat(id: string): Promise<ApiChat> {
  return apiFetch<ApiChat>(`/chats/${id}`);
}

export async function createChat(input: {
  familiaUserId?: number;
  especialidad?: string;
  ambito?: "familia" | "animal" | "equipo";
  kind?: "cliente" | "equipo";
  animal?: string;
  peerUserId?: number | string;
}): Promise<ApiChat> {
  return apiFetch<ApiChat>("/chats", {
    method: "POST",
    body: JSON.stringify({
      familia_user_id: input.familiaUserId,
      especialidad: input.especialidad,
      ambito: input.ambito,
      kind: input.kind,
      animal: input.animal,
      peer_user_id: input.peerUserId,
    }),
  });
}

export async function sendChatMessage(chatId: string, texto: string): Promise<ApiMensaje> {
  return apiFetch<ApiMensaje>(`/chats/${chatId}/messages`, {
    method: "POST",
    body: JSON.stringify({ texto }),
  });
}

export async function fetchChatMessages(chatId: string): Promise<ApiMensaje[]> {
  return apiFetch<ApiMensaje[]>(`/chats/${chatId}/messages`);
}

export async function markChatRead(chatId: string): Promise<void> {
  await apiFetch<{ success: boolean }>(`/chats/${chatId}/read`, { method: "POST" });
}

export async function fetchFamilias(): Promise<ApiFamilia[]> {
  return apiFetch<ApiFamilia[]>("/familias");
}

export async function fetchProfesionales(): Promise<ApiProfesionalEquipo[]> {
  return apiFetch<ApiProfesionalEquipo[]>("/profesionales");
}

export async function enviarUrgencia(
  profesionalId: number,
  urgencia: string,
  cuerpo: string
): Promise<{ success: boolean; delivered?: boolean }> {
  return apiFetch("/urgencias", {
    method: "POST",
    body: JSON.stringify({
      profesional_id: profesionalId,
      urgencia,
      cuerpo,
    }),
  });
}

export async function fetchAnimales(): Promise<ApiAnimal[]> {
  return apiFetch<ApiAnimal[]>("/animales");
}

export type AnimalPayload = {
  familiaUserId: number;
  nombre: string;
  especie?: string;
  raza?: string;
  sexo?: "macho" | "hembra";
  fechaNacimiento?: string;
  color?: string;
  peso?: string;
  notasProfesional?: string;
  fase?: string;
  faseInicio?: string;
  diarioUrl?: string;
};

export async function createAnimal(input: AnimalPayload): Promise<ApiAnimal> {
  return apiFetch<ApiAnimal>("/animales", {
    method: "POST",
    body: JSON.stringify({
      familia_user_id: input.familiaUserId,
      nombre: input.nombre,
      especie: input.especie,
      raza: input.raza,
      sexo: input.sexo,
      fechaNacimiento: input.fechaNacimiento,
      color: input.color,
      peso: input.peso,
      notasProfesional: input.notasProfesional,
      fase: input.fase,
      faseInicio: input.faseInicio,
      diarioUrl: input.diarioUrl,
    }),
  });
}

export async function updateAnimal(id: string, patch: Partial<AnimalPayload> & Partial<ApiAnimal>): Promise<ApiAnimal> {
  return apiFetch<ApiAnimal>(`/animales/${id}`, {
    method: "PATCH",
    body: JSON.stringify({
      nombre: patch.nombre,
      especie: patch.especie,
      raza: patch.raza,
      sexo: patch.sexo,
      fechaNacimiento: patch.fechaNacimiento,
      color: patch.color,
      peso: patch.peso,
      notasProfesional: patch.notasProfesional,
      notasTutor: patch.notasTutor,
      fase: patch.fase,
      faseInicio: patch.faseInicio,
      diarioUrl: patch.diarioUrl,
    }),
  });
}

export async function deleteAnimal(id: string): Promise<void> {
  await apiFetch<{ success: boolean }>(`/animales/${id}`, { method: "DELETE" });
}

export async function uploadAnimalFoto(id: string, file: File): Promise<ApiAnimal> {
  const form = new FormData();
  form.append("file", file);
  return apiFetch<ApiAnimal>(`/animales/${id}/foto`, {
    method: "POST",
    body: form,
  });
}

export function isSessionError(err: TerranimaApiError): boolean {
  return (
    err.status === 401
    || err.code === "rest_cookie_invalid_nonce"
    || err.code === "terranima_not_logged_in"
  );
}

export function isAccessDeniedError(err: TerranimaApiError): boolean {
  return err.status === 403 && err.code === "terranima_forbidden";
}
