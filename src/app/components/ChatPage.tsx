import { useState, useRef, useEffect } from "react";
import { Send, ArrowLeft, User, Users, AlertTriangle } from "lucide-react";
import { brand } from "../brand";
import {
  fetchChat,
  fetchChats,
  markChatRead,
  sendChatMessage,
  TerranimaApiError,
  type ApiChat,
  type ApiMensaje,
} from "../api/terranima";
import { isWpEmbedded } from "../wpConfig";
import { useLiveChatMessages } from "../useLiveChat";

interface Mensaje {
  id: string;
  texto: string;
  autor: "cliente" | "profesional";
  hora: string;
  fecha: string;
  leido: boolean;
}

type AmbitoChat = "familia" | "animal" | "dogcafe";

interface Chat {
  id: string;
  nombre: string;
  subtitulo: string;
  ambito: AmbitoChat;
  animal: string | null;
  familiaNombre?: string;
  mensajes: Mensaje[];
  noLeidos: number;
  enLinea: boolean;
  preview?: string;
  previewAutor?: "cliente" | "profesional" | null;
  previewHora?: string;
  previewFecha?: string;
}

const chatsIniciales: Chat[] = [
  {
    id: "1",
    nombre: "Educación canina",
    subtitulo: "Chat familiar",
    ambito: "familia",
    animal: null,
    familiaNombre: "Familia García López",
    enLinea: true,
    noLeidos: 1,
    mensajes: [
      { id: "1", texto: "Rocky se pone nervioso con truenos. ¿Podéis acompañarnos con alguna pauta respetuosa para toda la familia?", autor: "cliente", hora: "16:20", fecha: "2026-07-24", leido: true },
      { id: "2", texto: "Claro. Empezamos por un entorno seguro y refuerzo positivo; sin corrección punitiva. Te propongo una sesión el 22 de agosto.", autor: "profesional", hora: "17:05", fecha: "2026-07-24", leido: true },
      { id: "3", texto: "Perfecto, la pedimos desde el portal. Gracias.", autor: "cliente", hora: "17:40", fecha: "2026-07-24", leido: true },
      { id: "4", texto: "Hola María, ¿cómo estáis estos días con los ruidos en casa?", autor: "profesional", hora: "09:30", fecha: "2026-07-27", leido: false },
    ],
  },
  {
    id: "2",
    nombre: "Nutrición",
    subtitulo: "Chat familiar",
    ambito: "familia",
    animal: null,
    familiaNombre: "Familia García López",
    enLinea: true,
    noLeidos: 1,
    mensajes: [
      { id: "1", texto: "Tras la gastroenteritis de Rocky, mantenemos la transición a dieta blanda unos días más. Cualquier cambio, avísanos.", autor: "profesional", hora: "11:20", fecha: "2026-07-12", leido: true },
      { id: "2", texto: "De acuerdo, gracias. Va comiendo mejor.", autor: "cliente", hora: "12:05", fecha: "2026-07-12", leido: true },
      { id: "3", texto: "Hola María. Revisando las notas de Luna, te proponemos ajustar la dieta hipoalergénica. ¿Te va bien hablarlo el 3 de septiembre?", autor: "profesional", hora: "08:45", fecha: "2026-07-27", leido: false },
    ],
  },
  {
    id: "3",
    nombre: "Psicología",
    subtitulo: "Chat familiar",
    ambito: "familia",
    animal: null,
    familiaNombre: "Familia García López",
    enLinea: true,
    noLeidos: 0,
    mensajes: [
      { id: "1", texto: "Nos cuesta acompañar a Rocky cuando hay tormenta. ¿Podemos verlo en una cita individual?", autor: "cliente", hora: "18:10", fecha: "2026-07-25", leido: true },
      { id: "2", texto: "Sí. Reservad una cita de Psicología y lo vemos con calma.", autor: "profesional", hora: "09:05", fecha: "2026-07-27", leido: true },
    ],
  },
  {
    id: "dogcafe-a",
    nombre: "Dog Café · Grupo A",
    subtitulo: "Chat del grupo",
    ambito: "dogcafe",
    animal: null,
    familiaNombre: "Grupo A",
    enLinea: true,
    noLeidos: 0,
    mensajes: [
      { id: "1", texto: "Os dejo el enlace de la próxima sesión de Dog Café. Cualquier duda, escribid aquí al grupo.", autor: "profesional", hora: "10:00", fecha: "2026-07-27", leido: true },
    ],
  },
];

function mapApiChat(c: ApiChat, keepMensajes = false): Chat {
  return {
    id: c.id,
    nombre: c.nombre || c.especialidadLabel || "Chat",
    subtitulo: c.subtitulo || "Chat familiar",
    ambito: c.ambito === "dogcafe" || c.kind === "dogcafe" ? "dogcafe" : "familia",
    animal: c.animal,
    familiaNombre: c.familiaNombre,
    mensajes: keepMensajes ? (c.mensajes || []) : (c.mensajes?.length ? c.mensajes : []),
    noLeidos: c.noLeidos ?? 0,
    enLinea: !!c.enLinea,
    preview: c.preview,
    previewAutor: c.previewAutor,
    previewHora: c.previewHora,
    previewFecha: c.previewFecha,
  };
}

function agruparPorFecha(mensajes: Mensaje[]) {
  const grupos: Record<string, Mensaje[]> = {};
  mensajes.forEach(m => {
    if (!grupos[m.fecha]) grupos[m.fecha] = [];
    grupos[m.fecha].push(m);
  });
  return grupos;
}

function hoyIso() {
  return new Date().toISOString().slice(0, 10);
}

function ayerIso() {
  const d = new Date();
  d.setDate(d.getDate() - 1);
  return d.toISOString().slice(0, 10);
}

function formatFechaGrupo(dateStr: string, wpMode: boolean) {
  const hoy = wpMode ? hoyIso() : "2026-07-27";
  const ayer = wpMode ? ayerIso() : "2026-07-26";
  if (dateStr === hoy) return "Hoy";
  if (dateStr === ayer) return "Ayer";
  return new Date(dateStr + "T12:00:00").toLocaleDateString("es-ES", {
    weekday: "long",
    day: "numeric",
    month: "long",
  });
}

function previewUltimoMensaje(chat: Chat) {
  const ultimo = chat.mensajes[chat.mensajes.length - 1];
  if (ultimo) {
    const prefijo = ultimo.autor === "cliente" ? "Tú: " : "";
    return prefijo + ultimo.texto;
  }
  if (chat.preview) {
    const prefijo = chat.previewAutor === "cliente" ? "Tú: " : "";
    return prefijo + chat.preview;
  }
  return "Sin mensajes";
}

function horaUltimoMensaje(chat: Chat, wpMode: boolean) {
  const ultimo = chat.mensajes[chat.mensajes.length - 1];
  const fecha = ultimo?.fecha || chat.previewFecha;
  const hora = ultimo?.hora || chat.previewHora;
  if (!fecha || !hora) return "";
  const hoy = wpMode ? hoyIso() : "2026-07-27";
  if (fecha === hoy) return hora;
  return new Date(fecha + "T12:00:00").toLocaleDateString("es-ES", {
    day: "2-digit",
    month: "short",
  });
}

export function ChatPage({
  onUnreadChange,
  onComunicarEmergencia,
}: {
  onUnreadChange?: (n: number) => void;
  onComunicarEmergencia?: () => void;
}) {
  const wpMode = isWpEmbedded();
  const [chats, setChats] = useState<Chat[]>(wpMode ? [] : chatsIniciales);
  const [chatActivoId, setChatActivoId] = useState<string | null>(null);
  const [texto, setTexto] = useState("");
  const [escribiendo, setEscribiendo] = useState(false);
  const [loading, setLoading] = useState(wpMode);
  const [error, setError] = useState("");
  const [sending, setSending] = useState(false);
  const bottomRef = useRef<HTMLDivElement>(null);

  const chatActivo = chats.find(c => c.id === chatActivoId) ?? null;
  const unreadTotal = chats.reduce((n, c) => n + (c.noLeidos || 0), 0);

  useLiveChatMessages(
    chatActivoId,
    wpMode,
    (id, msgs: ApiMensaje[]) => {
      setChats(prev =>
        prev.map(c => {
          if (c.id !== id) return c;
          const prevLast = c.mensajes[c.mensajes.length - 1]?.id;
          const nextLast = msgs[msgs.length - 1]?.id;
          if (prevLast === nextLast && c.mensajes.length === msgs.length) return c;
          const last = msgs[msgs.length - 1];
          if (msgs.length > c.mensajes.length) void markChatRead(id);
          return {
            ...c,
            mensajes: msgs,
            noLeidos: 0,
            preview: last?.texto ?? c.preview,
            previewAutor: last?.autor ?? c.previewAutor,
            previewHora: last?.hora ?? c.previewHora,
            previewFecha: last?.fecha ?? c.previewFecha,
          };
        })
      );
    },
    sending,
  );

  useEffect(() => {
    onUnreadChange?.(unreadTotal);
  }, [unreadTotal, onUnreadChange]);

  useEffect(() => {
    if (!wpMode) return;
    let cancelled = false;
    setLoading(true);
    fetchChats()
      .then(list => {
        if (!cancelled) {
          setChats(
            list
              .filter(c => c.ambito !== "equipo" && c.kind !== "equipo")
              .map(c => mapApiChat(c))
          );
        }
      })
      .catch(err => {
        if (cancelled) return;
        setError(err instanceof TerranimaApiError ? err.message : "No se pudieron cargar los chats.");
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [wpMode]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: "smooth" });
  }, [chatActivo?.mensajes, escribiendo]);

  const abrirChat = async (id: string) => {
    setChatActivoId(id);
    setTexto("");
    setEscribiendo(false);
    setError("");

    if (wpMode) {
      try {
        const full = await fetchChat(id);
        setChats(prev =>
          prev.map(c => (c.id === id ? { ...mapApiChat(full, true), noLeidos: 0 } : c))
        );
        void markChatRead(id);
      } catch (err) {
        setError(err instanceof TerranimaApiError ? err.message : "No se pudo abrir el chat.");
      }
      return;
    }

    setChats(prev =>
      prev.map(c =>
        c.id === id
          ? { ...c, noLeidos: 0, mensajes: c.mensajes.map(m => ({ ...m, leido: true })) }
          : c
      )
    );
  };

  const enviar = async () => {
    const t = texto.trim();
    if (!t || !chatActivoId || sending) return;

    if (wpMode) {
      setSending(true);
      setError("");
      try {
        const msg = await sendChatMessage(chatActivoId, t);
        setChats(prev =>
          prev.map(c =>
            c.id === chatActivoId
              ? {
                  ...c,
                  mensajes: [...c.mensajes, msg],
                  preview: msg.texto,
                  previewAutor: msg.autor,
                  previewHora: msg.hora,
                  previewFecha: msg.fecha,
                }
              : c
          )
        );
        setTexto("");
      } catch (err) {
        setError(err instanceof TerranimaApiError ? err.message : "No se pudo enviar.");
      } finally {
        setSending(false);
      }
      return;
    }

    const nuevo: Mensaje = {
      id: String(Date.now()),
      texto: t,
      autor: "cliente",
      hora: new Date().toLocaleTimeString("es-ES", { hour: "2-digit", minute: "2-digit" }),
      fecha: "2026-07-27",
      leido: true,
    };
    setChats(prev =>
      prev.map(c => (c.id === chatActivoId ? { ...c, mensajes: [...c.mensajes, nuevo] } : c))
    );
    setTexto("");

    setTimeout(() => setEscribiendo(true), 800);
    setTimeout(() => {
      setEscribiendo(false);
      const respuestas = [
        "Gracias por escribirnos. Te respondemos en cuanto podamos.",
        "Queda anotado. Cualquier duda, aquí estamos.",
        "Perfecto, lo tenemos en cuenta. Cuidaros.",
        "De acuerdo. Seguimos acompañándoos.",
      ];
      const respuesta: Mensaje = {
        id: String(Date.now() + 1),
        texto: respuestas[Math.floor(Math.random() * respuestas.length)],
        autor: "profesional",
        hora: new Date().toLocaleTimeString("es-ES", { hour: "2-digit", minute: "2-digit" }),
        fecha: "2026-07-27",
        leido: false,
      };
      setChats(prev =>
        prev.map(c => (c.id === chatActivoId ? { ...c, mensajes: [...c.mensajes, respuesta] } : c))
      );
    }, 2500);
  };

  if (!chatActivo) {
    return (
      <div className="max-w-2xl mx-auto space-y-5">
        <div>
          <h1 className="font-display text-2xl font-semibold" style={{ color: brand.ciruela }}>
            Chats
          </h1>
        </div>

        {error && (
          <div className="rounded p-3 text-sm" style={{ background: brand.dangerSoft, color: brand.danger }}>
            {error}
          </div>
        )}

        <div
          className="rounded-lg overflow-hidden"
          style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
        >
          {loading ? (
            <div className="p-8 text-center text-sm" style={{ color: brand.carbonMuted }}>Cargando chats…</div>
          ) : chats.length === 0 ? (
            <div className="p-8 text-center text-sm" style={{ color: brand.carbonMuted }}>
              Aún no hay conversaciones.
            </div>
          ) : (
            chats.map((chat, index) => (
              <button
                key={chat.id}
                onClick={() => void abrirChat(chat.id)}
                className="w-full flex items-center gap-3 px-4 py-3.5 text-left transition-all"
                style={{
                  borderBottom: index < chats.length - 1 ? `1px solid ${brand.border}` : undefined,
                }}
                onMouseEnter={e => (e.currentTarget as HTMLElement).style.background = brand.crema}
                onMouseLeave={e => (e.currentTarget as HTMLElement).style.background = "transparent"}
              >
                <div className="relative flex-shrink-0">
                  <div
                    className="w-11 h-11 rounded-full flex items-center justify-center"
                    style={{ background: brand.mostazaSoft }}
                  >
                    <Users size={18} style={{ color: brand.carbon }} />
                  </div>
                  {chat.enLinea && (
                    <div
                      className="absolute bottom-0 right-0 w-3 h-3 rounded-full border-2"
                      style={{ background: brand.mostaza, borderColor: brand.cremaCard }}
                    />
                  )}
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex items-center justify-between gap-2">
                    <p className="text-sm font-semibold truncate" style={{ color: brand.carbon }}>
                      {chat.nombre}
                    </p>
                    <span className="text-xs flex-shrink-0" style={{ color: brand.carbonMuted }}>
                      {horaUltimoMensaje(chat, wpMode)}
                    </span>
                  </div>
                  <p className="text-xs mt-0.5 truncate" style={{ color: brand.carbonMuted }}>
                    {chat.ambito === "dogcafe" ? "Chat del grupo" : (chat.familiaNombre || "Chat familiar")}
                  </p>
                  <p
                    className="text-xs mt-1 truncate"
                    style={{
                      color: chat.noLeidos > 0 ? brand.carbon : brand.carbonMuted,
                      fontWeight: chat.noLeidos > 0 ? 500 : 400,
                    }}
                  >
                    {previewUltimoMensaje(chat)}
                  </p>
                </div>
                {chat.noLeidos > 0 && (
                  <span
                    className="w-5 h-5 rounded-full text-xs flex items-center justify-center font-semibold flex-shrink-0"
                    style={{ background: brand.mostaza, color: brand.carbon }}
                  >
                    {chat.noLeidos}
                  </span>
                )}
              </button>
            ))
          )}
        </div>

        {onComunicarEmergencia && (
          <button
            type="button"
            onClick={onComunicarEmergencia}
            className="w-full flex items-center justify-center gap-2 py-3 rounded-lg text-sm font-semibold transition-all"
            style={{
              background: brand.dangerSoft,
              color: brand.danger,
              border: `1px solid ${brand.danger}33`,
            }}
            onMouseEnter={e => {
              (e.currentTarget as HTMLElement).style.background = brand.danger;
              (e.currentTarget as HTMLElement).style.color = brand.crema;
            }}
            onMouseLeave={e => {
              (e.currentTarget as HTMLElement).style.background = brand.dangerSoft;
              (e.currentTarget as HTMLElement).style.color = brand.danger;
            }}
          >
            <AlertTriangle size={16} />
            Comunicar una emergencia
          </button>
        )}
      </div>
    );
  }

  const grupos = agruparPorFecha(chatActivo.mensajes);

  return (
    <div className="max-w-2xl mx-auto flex flex-col" style={{ height: "calc(100dvh - 7.5rem)" }}>
      <div
        className="flex items-center gap-3 px-4 py-3.5 rounded-t-lg flex-shrink-0"
        style={{ background: brand.cremaCard, borderBottom: `1px solid ${brand.border}`, border: `1px solid ${brand.border}`, borderBottomWidth: 1 }}
      >
        <button
          onClick={() => setChatActivoId(null)}
          className="w-8 h-8 rounded-full flex items-center justify-center transition-colors flex-shrink-0"
          style={{ color: brand.carbonMuted }}
          title="Volver a chats"
          onMouseEnter={e => (e.currentTarget as HTMLElement).style.background = brand.crema}
          onMouseLeave={e => (e.currentTarget as HTMLElement).style.background = "transparent"}
        >
          <ArrowLeft size={16} />
        </button>
        <div
          className="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0"
          style={{ background: brand.mostazaSoft }}
        >
          <Users size={17} style={{ color: brand.carbon }} />
        </div>
        <div className="flex-1 min-w-0">
          <p className="font-display text-sm font-semibold truncate" style={{ color: brand.ciruela }}>
            {chatActivo.nombre}
          </p>
          <div className="flex items-center gap-1.5">
            {chatActivo.enLinea ? (
              <>
                <div className="w-1.5 h-1.5 rounded-full" style={{ background: brand.mostaza }} />
                <span className="text-xs" style={{ color: brand.carbonMuted }}>
                  Familia · Disponible ahora
                </span>
              </>
            ) : (
              <span className="text-xs truncate" style={{ color: brand.carbonMuted }}>
                {chatActivo.familiaNombre || "Chat familiar"}
              </span>
            )}
          </div>
        </div>
      </div>

      {error && (
        <div className="px-4 py-2 text-xs" style={{ background: brand.dangerSoft, color: brand.danger }}>
          {error}
        </div>
      )}

      <div className="flex-1 overflow-y-auto px-5 py-4 space-y-4" style={{ background: brand.crema }}>
        {Object.entries(grupos).map(([fecha, msgs]) => (
          <div key={fecha}>
            <div className="flex items-center gap-3 mb-4">
              <div className="flex-1 h-px" style={{ background: brand.border }} />
              <span className="text-xs px-2 capitalize" style={{ color: brand.carbonMuted }}>
                {formatFechaGrupo(fecha, wpMode)}
              </span>
              <div className="flex-1 h-px" style={{ background: brand.border }} />
            </div>
            <div className="space-y-2">
              {msgs.map(msg => {
                const isClient = msg.autor === "cliente";
                return (
                  <div key={msg.id} className={`flex ${isClient ? "justify-end" : "justify-start"}`}>
                    {!isClient && (
                      <div
                        className="w-7 h-7 rounded-full flex items-center justify-center flex-shrink-0 mr-2 mt-1"
                        style={{ background: brand.ciruelaSoft }}
                      >
                        <User size={13} style={{ color: brand.ciruela }} />
                      </div>
                    )}
                    <div className="max-w-xs md:max-w-sm">
                      <div
                        className="rounded-2xl px-4 py-2.5 text-sm"
                        style={{
                          background: isClient ? brand.ciruela : brand.cremaCard,
                          color: isClient ? brand.crema : brand.carbon,
                          borderBottomRightRadius: isClient ? "4px" : undefined,
                          borderBottomLeftRadius: !isClient ? "4px" : undefined,
                          border: isClient ? undefined : `1px solid ${brand.border}`,
                        }}
                      >
                        {msg.texto}
                      </div>
                      <div className={`flex items-center gap-1 mt-0.5 ${isClient ? "justify-end" : ""}`}>
                        <span className="text-xs" style={{ color: brand.carbonMuted }}>{msg.hora}</span>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        ))}

        {escribiendo && (
          <div className="flex justify-start items-end gap-2">
            <div
              className="w-7 h-7 rounded-full flex items-center justify-center flex-shrink-0"
              style={{ background: brand.ciruelaSoft }}
            >
              <User size={13} style={{ color: brand.ciruela }} />
            </div>
            <div
              className="rounded-2xl px-4 py-3 rounded-bl-sm"
              style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
            >
              <div className="flex items-center gap-1">
                {[0, 1, 2].map(i => (
                  <div
                    key={i}
                    className="w-1.5 h-1.5 rounded-full animate-bounce"
                    style={{ background: brand.carbonFaint, animationDelay: `${i * 0.15}s` }}
                  />
                ))}
              </div>
            </div>
          </div>
        )}
        <div ref={bottomRef} />
      </div>

      <div
        className="flex items-center gap-3 px-4 py-3 rounded-b-lg flex-shrink-0"
        style={{ background: brand.cremaCard, border: `1px solid ${brand.border}`, borderTopWidth: 1 }}
      >
        <input
          type="text"
          value={texto}
          onChange={e => setTexto(e.target.value)}
          onKeyDown={e => {
            if (e.key === "Enter" && !e.shiftKey) {
              e.preventDefault();
              void enviar();
            }
          }}
          placeholder="Escribe un mensaje…"
          className="flex-1 px-4 py-2 rounded-full text-sm outline-none"
          style={{
            background: brand.crema,
            border: `1px solid ${brand.border}`,
            color: brand.carbon,
          }}
        />
        <button
          onClick={() => void enviar()}
          disabled={!texto.trim() || sending}
          className="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0 transition-all disabled:opacity-40"
          style={{
            background: texto.trim() ? brand.mostaza : brand.carbonFaint,
            color: brand.carbon,
          }}
        >
          <Send size={16} />
        </button>
      </div>
    </div>
  );
}
