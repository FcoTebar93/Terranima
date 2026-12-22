import { useEffect, useState } from "react";
import { CalendarDays, Plus, ChevronDown, Check } from "lucide-react";
import { brand, especialidades, profesionalPorEspecialidad, Especialidad, animalCompatibleConEspecialidad } from "../brand";
import { createCita, fetchCitas, fetchAnimales, fetchPlanes, patchCita, restantesParaCita, textoCupo, TerranimaApiError, type ApiPlan } from "../api/terranima";
import { citaDentroDeHorizonte, fechaLocalIso, sumarDiasIso } from "../format";
import { isWpEmbedded } from "../wpConfig";

interface Cita {
  id: string;
  fecha: string;
  hora: string;
  tipo: string;
  profesional: string;
  animal: string;
  estado: "confirmada" | "pendiente" | "completada" | "cancelada" | "rechazada";
  notas?: string;
  soloProfesional?: boolean;
  fija?: boolean;
  fechaPropuesta?: string | null;
  horaPropuesta?: string | null;
}

const citasData: Cita[] = [
  { id: "1", fecha: "2026-08-22", hora: "11:00", tipo: "Educación canina", profesional: "Educación canina", animal: "Rocky", estado: "confirmada" },
  { id: "2", fecha: "2026-09-03", hora: "16:30", tipo: "Nutrición", profesional: "Nutrición", animal: "Luna", estado: "pendiente" },
  {
    id: "5",
    fecha: "2026-08-28",
    hora: "18:00",
    tipo: "Grupo de desarrollo",
    profesional: "Educación canina",
    animal: "Rocky",
    estado: "confirmada",
    soloProfesional: true,
    notas: "Sesión 3 del bono de grupos de desarrollo.",
  },
  { id: "3", fecha: "2026-07-10", hora: "09:00", tipo: "Nutrición", profesional: "Nutrición", animal: "Rocky", estado: "completada", notas: "Ajuste de ración y transición a dieta blanda durante 5 días." },
  { id: "4", fecha: "2026-06-05", hora: "17:00", tipo: "Educación canina", profesional: "Educación canina", animal: "Luna", estado: "completada", notas: "Trabajo de habituación al transporte y refuerzo positivo." },
];

const horarios = ["09:00", "09:30", "10:00", "10:30", "11:00", "11:30", "16:00", "16:30", "17:00", "17:30"];

const planesDemo: ApiPlan[] = [
  {
    id: "plan-edu",
    titulo: "Plan de Acompañamiento",
    subtitulo: "Educación canina",
    tipo: "plan",
    servicio: "educacion",
    estado: "activo",
    fechaInicio: "2026-01-01",
    fechaFin: "2026-12-31",
    sesionesTotal: 12,
    sesionesUsadas: 4,
    sesionesRestantes: 1,
    accesoPorCaducidad: true,
    progresoPct: 97,
    progresoLabel: "Tiempo del plan",
    detalle: "Acceso hasta el 31 de diciembre de 2026",
  },
  {
    id: "plan-nut",
    titulo: "Plan de Acompañamiento",
    subtitulo: "Nutrición",
    tipo: "plan",
    servicio: "nutricion",
    estado: "activo",
    fechaInicio: "2026-01-01",
    fechaFin: "2026-12-31",
    sesionesTotal: 4,
    sesionesUsadas: 1,
    sesionesRestantes: 1,
    accesoPorCaducidad: true,
    progresoPct: 97,
    progresoLabel: "Tiempo del plan",
    detalle: "Acceso hasta el 31 de diciembre de 2026",
  },
  {
    id: "plan-dc",
    titulo: "Plan de Acompañamiento",
    subtitulo: "Dog Café",
    tipo: "plan",
    servicio: "terapia_grupal",
    estado: "activo",
    fechaInicio: "2026-01-01",
    fechaFin: "2026-12-31",
    sesionesTotal: 12,
    sesionesUsadas: 6,
    sesionesRestantes: 1,
    accesoPorCaducidad: true,
    progresoPct: 97,
    progresoLabel: "Tiempo del plan",
    detalle: "Acceso hasta el 31 de diciembre de 2026",
  },
  {
    id: "bono-des",
    titulo: "Bono grupos de desarrollo",
    subtitulo: "Sesiones grupales con el equipo",
    tipo: "bono",
    servicio: "bono_desarrollo",
    estado: "activo",
    sesionesTotal: 8,
    sesionesUsadas: 2,
    sesionesRestantes: 6,
    progresoPct: 25,
    progresoLabel: "Sesiones usadas",
    detalle: "Has usado 2 de 8 sesiones",
  },
];

function formatFecha(dateStr: string) {
  const d = new Date(dateStr + "T12:00:00");
  return d.toLocaleDateString("es-ES", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
}

interface CitasPageProps {
  dogcafePendienteAsignacion?: boolean;
}

export function CitasPage({ dogcafePendienteAsignacion }: CitasPageProps = {}) {
  const wpMode = isWpEmbedded();
  const [tab, setTab] = useState<"proximas" | "historial" | "nueva">("proximas");
  const [citas, setCitas] = useState<Cita[]>(wpMode ? [] : citasData);
  const [expandedCita, setExpandedCita] = useState<string | null>(null);
  const [form, setForm] = useState({ fecha: "", hora: "", tipo: "" as Especialidad | "", animal: "", notas: "" });
  const [formSent, setFormSent] = useState(false);
  const [loading, setLoading] = useState(wpMode);
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [savingId, setSavingId] = useState<string | null>(null);
  const [horario, setHorario] = useState<{ id: string; fecha: string; hora: string } | null>(null);
  const [animalesFamilia, setAnimalesFamilia] = useState(wpMode ? [] as Array<{ nombre: string; especie: string }> : [
    { nombre: "Luna", especie: "Gato" },
    { nombre: "Rocky", especie: "Perro" },
  ]);
  const [planes, setPlanes] = useState<ApiPlan[] | null>(wpMode ? null : planesDemo);

  const cupo = planes === null || !form.tipo ? null : restantesParaCita(planes, form.tipo);
  const hoy = fechaLocalIso();
  const maxFecha = sumarDiasIso(hoy, 30);
  const proximas = citas
    .filter(
      c => c.fecha >= hoy && c.estado !== "cancelada" && c.estado !== "completada" && c.estado !== "rechazada"
    )
    .sort((a, b) => (a.fecha + a.hora).localeCompare(b.fecha + b.hora));
  const historial = citas
    .filter(c => c.fecha < hoy || c.estado === "completada" || c.estado === "cancelada" || c.estado === "rechazada")
    .sort((a, b) => (b.fecha + b.hora).localeCompare(a.fecha + a.hora));

  useEffect(() => {
    if (!wpMode) return;
    let cancelled = false;
    setLoading(true);
    fetchCitas()
      .then(list => {
        if (cancelled) return;
        setCitas(list.map(c => ({
          id: c.id,
          fecha: c.fecha,
          hora: c.hora,
          tipo: c.tipo,
          profesional: c.profesional,
          animal: c.animal,
          estado: c.estado,
          notas: c.notas ?? undefined,
          soloProfesional: c.soloProfesional,
          fija: c.fija,
          fechaPropuesta: c.fechaPropuesta,
          horaPropuesta: c.horaPropuesta,
        })));
      })
      .catch(err => {
        if (cancelled) return;
        setError(err instanceof TerranimaApiError ? err.message : "No se pudieron cargar las citas.");
        setCitas([]);
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    fetchAnimales()
      .then(list => {
        if (cancelled) return;
        const mapped = list.map(a => ({ nombre: a.nombre, especie: a.especie || "" }));
        setAnimalesFamilia(mapped);
        setForm(f => ({ ...f, animal: f.animal || mapped[0]?.nombre || "" }));
      })
      .catch(() => {
        if (!cancelled) setAnimalesFamilia([]);
      });
    fetchPlanes()
      .then(list => {
        if (cancelled) return;
        setPlanes(list);
      })
      .catch(() => {
        if (!cancelled) setPlanes([]);
      });
    return () => {
      cancelled = true;
    };
  }, [wpMode]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.tipo) return;
    if (!citaDentroDeHorizonte(form.fecha, hoy)) {
      setError("La cita tiene que ser entre hoy y los próximos 30 días.");
      return;
    }
    if (cupo === 0) {
      setError(textoCupo(form.tipo, 0, planes ?? []));
      return;
    }
    setSubmitting(true);
    setError("");
    try {
      if (wpMode) {
        const created = await createCita({
          fecha: form.fecha,
          hora: form.hora,
          tipo: form.tipo,
          animal: form.animal,
          notas: form.notas,
        });
        setCitas(prev => [{
          id: created.id,
          fecha: created.fecha,
          hora: created.hora,
          tipo: created.tipo,
          profesional: created.profesional,
          animal: created.animal,
          estado: created.estado,
          notas: created.notas ?? undefined,
          soloProfesional: created.soloProfesional,
        }, ...prev]);
        setPlanes(await fetchPlanes());
      } else {
        const profesional = profesionalPorEspecialidad[form.tipo];
        const nueva: Cita = {
          id: String(Date.now()),
          fecha: form.fecha,
          hora: form.hora,
          tipo: form.tipo,
          profesional,
          animal: form.animal,
          notas: form.notas || undefined,
          estado: "pendiente",
        };
        setCitas(prev => [nueva, ...prev]);
      }
      setFormSent(true);
      setTimeout(() => {
        setFormSent(false);
        setTab("proximas");
        setForm({ fecha: "", hora: "", tipo: "", animal: animalesFamilia[0]?.nombre ?? "", notas: "" });
      }, 1500);
    } catch (err) {
      setError(err instanceof TerranimaApiError ? err.message : "No se pudo enviar la solicitud.");
    } finally {
      setSubmitting(false);
    }
  };

  const cancelarCita = async (cita: Cita) => {
    setSavingId(cita.id);
    setError("");
    try {
      if (wpMode) {
        const updated = await patchCita(cita.id, { estado: "cancelada" });
        setCitas(prev => prev.map(c => (c.id === cita.id ? { ...c, ...updated } : c)));
      } else {
        setCitas(prev => prev.map(c => (c.id === cita.id ? { ...c, estado: "cancelada" } : c)));
      }
      setExpandedCita(null);
    } catch (err) {
      setError(err instanceof TerranimaApiError ? err.message : "No se pudo cancelar la cita.");
    } finally {
      setSavingId(null);
    }
  };

  const proponerDia = async (cita: Cita) => {
    if (!horario || horario.id !== cita.id || !horario.fecha || !horario.hora) return;
    if (!citaDentroDeHorizonte(horario.fecha, hoy)) {
      setError("La cita tiene que ser entre hoy y los próximos 30 días.");
      return;
    }
    setSavingId(cita.id);
    setError("");
    try {
      if (wpMode) {
        const updated = await patchCita(cita.id, { fecha: horario.fecha, hora: horario.hora });
        setCitas(prev => prev.map(c => (c.id === cita.id ? { ...c, ...updated } : c)));
      } else {
        setCitas(prev => prev.map(c => (
          c.id === cita.id ? { ...c, fechaPropuesta: horario.fecha, horaPropuesta: horario.hora } : c
        )));
      }
      setHorario(null);
    } catch (err) {
      setError(err instanceof TerranimaApiError ? err.message : "No se pudo proponer el día.");
    } finally {
      setSavingId(null);
    }
  };

  return (
    <div className="max-w-3xl mx-auto space-y-5">
      <div>
        <h1 className="font-display text-2xl font-semibold" style={{ color: brand.ciruela }}>Citas</h1>
      </div>

      {error && (
        <p className="text-sm px-3 py-2 rounded" style={{ background: brand.dangerSoft, color: brand.danger }}>
          {error}
        </p>
      )}

      {dogcafePendienteAsignacion && (
        <div
          className="rounded-lg px-4 py-3 text-sm"
          style={{ background: brand.mostazaSoft, border: `1px solid ${brand.border}`, color: brand.carbon }}
        >
          Dog Café: <strong>pendiente de asignación</strong>. Cuando tu educador te asigne a un grupo, verás aquí las sesiones programadas.
        </div>
      )}

      <div
        className="flex gap-0"
        style={{ background: brand.cremaCard, border: `1px solid ${brand.border}`, borderRadius: "0.375rem", padding: "3px" }}
      >
        {[
          { id: "proximas" as const, label: `Próximas (${proximas.length})` },
          { id: "historial" as const, label: `Historial (${historial.length})` },
          { id: "nueva" as const, label: "Pedir cita" },
        ].map(t => (
          <button
            key={t.id}
            onClick={() => setTab(t.id)}
            className="flex-1 py-2 text-sm font-medium rounded transition-all"
            style={{
              background: tab === t.id ? brand.mostaza : "transparent",
              color: tab === t.id ? brand.carbon : brand.carbonMuted,
            }}
          >
            {t.label}
          </button>
        ))}
      </div>

      {tab === "proximas" && (
        <div className="space-y-3">
          {loading ? (
            <p className="text-sm text-center py-8" style={{ color: brand.carbonMuted }}>Cargando citas…</p>
          ) : proximas.length === 0 ? (
            <div
              className="rounded-lg p-8 text-center"
              style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
            >
              <CalendarDays size={32} className="mx-auto mb-2" style={{ color: brand.carbonFaint }} />
              <p className="text-sm font-medium" style={{ color: brand.carbonMuted }}>
                {dogcafePendienteAsignacion ? "Pendiente de asignación a Dog Café" : "No hay citas próximas"}
              </p>
              {!dogcafePendienteAsignacion && (
                <button
                  onClick={() => setTab("nueva")}
                  className="mt-3 text-xs font-medium px-3 py-1.5 rounded"
                  style={{ background: brand.mostaza, color: brand.carbon }}
                >
                  Pedir cita
                </button>
              )}
            </div>
          ) : (
            proximas.map(cita => {
              const expanded = expandedCita === cita.id;
              return (
                <div
                  key={cita.id}
                  className="rounded-lg overflow-hidden transition-all"
                  style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
                >
                  <button
                    className="w-full flex items-center gap-4 px-5 py-4 text-left"
                    onClick={() => setExpandedCita(expanded ? null : cita.id)}
                  >
                    <div
                      className="w-12 h-12 rounded-lg flex flex-col items-center justify-center flex-shrink-0"
                      style={{ background: brand.ciruelaSoft }}
                    >
                      <span className="text-xs font-bold font-display" style={{ color: brand.ciruela, lineHeight: 1 }}>
                        {new Date(cita.fecha + "T12:00:00").getDate()}
                      </span>
                      <span className="text-xs" style={{ color: brand.carbonMuted }}>
                        {new Date(cita.fecha + "T12:00:00").toLocaleString("es-ES", { month: "short" })}
                      </span>
                    </div>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-2 flex-wrap">
                        <p className="text-sm font-semibold truncate" style={{ color: brand.carbon }}>{cita.tipo}</p>
                        {cita.soloProfesional && (
                          <span
                            className="text-xs px-1.5 py-0.5 rounded flex-shrink-0"
                            style={{ background: brand.azulNocheSoft, color: brand.azulNoche }}
                          >
                            Equipo
                          </span>
                        )}
                      </div>
                      <p className="text-xs mt-0.5 truncate" style={{ color: brand.carbonMuted }}>
                        {cita.hora} h · {cita.profesional} · {cita.animal}
                        {cita.estado === "pendiente" ? " · Pendiente de confirmación" : ""}
                      </p>
                    </div>
                    <ChevronDown
                      size={16}
                      className={`flex-shrink-0 transition-transform ${expanded ? "rotate-180" : ""}`}
                      style={{ color: brand.carbonMuted }}
                    />
                  </button>
                  {expanded && (
                    <div className="px-5 pb-4 space-y-3" style={{ borderTop: `1px solid ${brand.border}` }}>
                      <div className="grid grid-cols-2 gap-3 pt-3">
                        <div>
                          <p className="text-xs" style={{ color: brand.carbonMuted }}>Fecha completa</p>
                          <p className="text-sm font-medium mt-0.5 capitalize" style={{ color: brand.carbon }}>
                            {formatFecha(cita.fecha)}
                          </p>
                        </div>
                        <div>
                          <p className="text-xs" style={{ color: brand.carbonMuted }}>{cita.fija ? "Grupo" : "Animal"}</p>
                          <p className="text-sm font-medium mt-0.5" style={{ color: brand.carbon }}>{cita.animal}</p>
                        </div>
                      </div>
                      {cita.notas && (
                        <div className="p-3 rounded" style={{ background: brand.crema }}>
                          <p className="text-xs font-medium mb-1" style={{ color: brand.carbonMuted }}>Notas</p>
                          <p className="text-sm" style={{ color: brand.carbon }}>{cita.notas}</p>
                        </div>
                      )}
                      {cita.fechaPropuesta && cita.horaPropuesta && (
                        <p className="text-xs px-3 py-2 rounded" style={{ background: brand.mostazaSoft, color: brand.carbon }}>
                          Has propuesto el {formatFecha(cita.fechaPropuesta)} a las {cita.horaPropuesta}. El día actual se mantiene hasta que el equipo lo acepte.
                        </p>
                      )}
                      {horario?.id === cita.id ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                          <input
                            type="date"
                            value={horario.fecha}
                            min={hoy}
                            max={maxFecha}
                            onChange={e => setHorario(h => h ? { ...h, fecha: e.target.value } : h)}
                            className="px-3 py-2 rounded text-sm outline-none"
                            style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                          />
                          <select
                            value={horario.hora}
                            onChange={e => setHorario(h => h ? { ...h, hora: e.target.value } : h)}
                            className="px-3 py-2 rounded text-sm outline-none"
                            style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                          >
                            <option value="">Hora…</option>
                            {horarios.map(h => <option key={h}>{h}</option>)}
                          </select>
                          <button
                            type="button"
                            disabled={savingId === cita.id}
                            onClick={() => void proponerDia(cita)}
                            className="py-2 rounded text-sm font-semibold disabled:opacity-60"
                            style={{ background: brand.mostaza, color: brand.carbon }}
                          >
                            Enviar propuesta
                          </button>
                          <button
                            type="button"
                            onClick={() => setHorario(null)}
                            className="py-2 rounded text-sm"
                            style={{ color: brand.carbonMuted }}
                          >
                            Volver
                          </button>
                        </div>
                      ) : cita.fija ? (
                        <p className="text-xs" style={{ color: brand.carbonMuted }}>
                          Esta sesión de Dog Café tiene el día fijado por el grupo. No se puede cambiar ni cancelar desde aquí.
                        </p>
                      ) : (
                        <div className="flex gap-2">
                          <button
                            type="button"
                            disabled={savingId === cita.id}
                            onClick={() => setHorario({ id: cita.id, fecha: "", hora: "" })}
                            className="flex-1 py-2.5 rounded text-sm font-semibold disabled:opacity-60"
                            style={{ background: brand.crema, color: brand.carbon, border: `1px solid ${brand.borderStrong}` }}
                          >
                            Proponer otro día
                          </button>
                          <button
                            type="button"
                            disabled={savingId === cita.id}
                            onClick={() => void cancelarCita(cita)}
                            className="flex-1 py-2.5 rounded text-sm font-semibold disabled:opacity-60"
                            style={{ background: brand.dangerSoft, color: brand.danger }}
                          >
                            Cancelar cita
                          </button>
                        </div>
                      )}
                    </div>
                  )}
                </div>
              );
            })
          )}
          <button
            onClick={() => setTab("nueva")}
            className="w-full flex items-center justify-center gap-2 py-3 rounded-lg text-sm font-medium transition-all"
            style={{ background: brand.mostazaSoft, color: brand.carbon, border: `1px dashed ${brand.mostaza}66` }}
            onMouseEnter={e => (e.currentTarget as HTMLElement).style.background = brand.mostaza}
            onMouseLeave={e => (e.currentTarget as HTMLElement).style.background = brand.mostazaSoft}
          >
            <Plus size={16} />
            Pedir nueva cita
          </button>
        </div>
      )}

      {tab === "historial" && (
        <div className="space-y-3">
          {loading ? (
            <p className="text-sm text-center py-8" style={{ color: brand.carbonMuted }}>Cargando…</p>
          ) : historial.length === 0 ? (
            <div
              className="rounded-lg p-8 text-center"
              style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
            >
              <p className="text-sm font-medium" style={{ color: brand.carbonMuted }}>Aún no hay citas en el historial</p>
            </div>
          ) : (
            historial.map(cita => (
              <div
                key={cita.id}
                className="rounded-lg px-5 py-4"
                style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
              >
                <p className="text-sm font-semibold" style={{ color: brand.carbon }}>{cita.tipo}</p>
                <p className="text-xs mt-0.5" style={{ color: brand.carbonMuted }}>
                  {formatFecha(cita.fecha)} · {cita.hora} h · {cita.estado}
                  {cita.fija ? " · Dog Café" : ""}
                </p>
              </div>
            ))
          )}
        </div>
      )}

      {tab === "nueva" && (
        <div className="rounded-lg" style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}>
          <div className="px-5 py-4" style={{ borderBottom: `1px solid ${brand.border}` }}>
            <h3 className="font-display text-base font-semibold" style={{ color: brand.ciruela }}>
              Solicitar nueva cita
            </h3>
            <p className="text-xs mt-0.5" style={{ color: brand.carbonMuted }}>
              {planes === null && form.tipo
                ? "Consultando el plan…"
                : !form.tipo
                  ? "Cuéntanos qué necesitáis y el equipo te responderá"
                  : textoCupo(form.tipo, cupo, planes ?? [])}
            </p>
          </div>
          {formSent ? (
            <div className="p-8 flex flex-col items-center gap-3">
              <div
                className="w-12 h-12 rounded-full flex items-center justify-center"
                style={{ background: brand.successSoft }}
              >
                <Check size={24} style={{ color: brand.success }} />
              </div>
              <p className="text-sm font-semibold" style={{ color: brand.carbon }}>Solicitud enviada</p>
              <p className="text-xs text-center" style={{ color: brand.carbonMuted }}>
                Te confirmaremos la cita en breve.
              </p>
            </div>
          ) : (
            <form onSubmit={handleSubmit} className="p-5 space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <label className="text-xs font-medium" style={{ color: brand.carbon }}>Especialidad</label>
                  <select
                    value={form.tipo}
                    onChange={e => {
                      const tipo = e.target.value as Especialidad | "";
                      setForm(f => {
                        const opciones = tipo
                          ? animalesFamilia.filter(a => animalCompatibleConEspecialidad(a.especie, tipo))
                          : animalesFamilia;
                        const animal = opciones.some(a => a.nombre === f.animal)
                          ? f.animal
                          : (opciones[0]?.nombre ?? f.animal);
                        return { ...f, tipo, animal };
                      });
                    }}
                    required
                    className="w-full px-3 py-2 rounded text-sm outline-none"
                    style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                  >
                    <option value="">Seleccionar…</option>
                    {especialidades.map(t => <option key={t} value={t}>{t}</option>)}
                  </select>
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-medium" style={{ color: brand.carbon }}>Animal</label>
                  <select
                    value={form.animal}
                    onChange={e => setForm(f => ({ ...f, animal: e.target.value }))}
                    className="w-full px-3 py-2 rounded text-sm outline-none"
                    style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                  >
                    {(form.tipo
                      ? animalesFamilia.filter(a => animalCompatibleConEspecialidad(a.especie, form.tipo))
                      : animalesFamilia
                    ).map(a => (
                      <option key={a.nombre} value={a.nombre}>{a.nombre}</option>
                    ))}
                    {animalesFamilia.length === 0 && <option value="">Sin animales en el expediente</option>}
                  </select>
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-medium" style={{ color: brand.carbon }}>Fecha</label>
                  <input
                    type="date"
                    value={form.fecha}
                    onChange={e => setForm(f => ({ ...f, fecha: e.target.value }))}
                    min={hoy}
                    max={maxFecha}
                    required
                    className="w-full px-3 py-2 rounded text-sm outline-none"
                    style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                  />
                  <p className="text-xs" style={{ color: brand.carbonMuted }}>
                    Hasta un mes vista ({formatFecha(maxFecha)}).
                  </p>
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-medium" style={{ color: brand.carbon }}>Hora</label>
                  <select
                    value={form.hora}
                    onChange={e => setForm(f => ({ ...f, hora: e.target.value }))}
                    required
                    className="w-full px-3 py-2 rounded text-sm outline-none"
                    style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                  >
                    <option value="">Seleccionar…</option>
                    {horarios.map(h => <option key={h}>{h}</option>)}
                  </select>
                </div>
                <div className="space-y-1.5 sm:col-span-2">
                  <label className="text-xs font-medium" style={{ color: brand.carbon }}>Notas adicionales</label>
                  <textarea
                    value={form.notas}
                    onChange={e => setForm(f => ({ ...f, notas: e.target.value }))}
                    rows={3}
                    placeholder="Cuéntanos el motivo de la consulta o lo que os preocupa…"
                    className="w-full px-3 py-2 rounded text-sm outline-none resize-none"
                    style={{ background: brand.crema, border: `1px solid ${brand.borderStrong}`, color: brand.carbon }}
                  />
                </div>
              </div>
              <div className="flex justify-end gap-2 pt-1">
                <button
                  type="button"
                  onClick={() => setTab("proximas")}
                  className="px-4 py-2 rounded text-sm font-medium transition-all"
                  style={{ background: brand.crema, color: brand.carbonMuted }}
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  disabled={submitting || cupo === 0}
                  className="px-5 py-2 rounded text-sm font-semibold transition-all disabled:opacity-60"
                  style={{ background: brand.mostaza, color: brand.carbon }}
                  onMouseEnter={e => (e.currentTarget as HTMLElement).style.background = brand.mostazaHover}
                  onMouseLeave={e => (e.currentTarget as HTMLElement).style.background = brand.mostaza}
                >
                  {submitting ? "Enviando…" : "Solicitar cita"}
                </button>
              </div>
            </form>
          )}
        </div>
      )}
    </div>
  );
}
