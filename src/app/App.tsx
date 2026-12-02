import React, { useEffect, useMemo, useState } from "react";
import { Toaster } from "sonner";
import { LoginPage, AppUser } from "./components/LoginPage";
import { MainLayout, Section } from "./components/MainLayout";
import { DashboardPage } from "./components/DashboardPage";
import { PerfilPage } from "./components/PerfilPage";
import { CitasPage } from "./components/CitasPage";
import { InformesPage } from "./components/InformesPage";
import { ChatPage } from "./components/ChatPage";
import { UrgenciasPage } from "./components/UrgenciasPage";
import { ProfCitasPage } from "./components/ProfCitasPage";
import { ProfChatPage } from "./components/ProfChatPage";
import { ProfCasosPage } from "./components/ProfCasosPage";
import { Especialidad, isProfesionalTipo, TIPO_PROFESIONAL, brand } from "./brand";
import { citasDemoIniciales } from "./demoData";
import { fetchMe, fetchChats, logout, TerranimaApiError, isAccessDeniedError } from "./api/terranima";
import { isWpEmbedded } from "./wpConfig";
import type { ProfFocus } from "./profNav";

function AccessDenied({ message, onBack }: { message: string; onBack: () => void }) {
  return (
    <div className="min-h-screen flex items-center justify-center px-4" style={{ background: brand.crema }}>
      <div
        className="max-w-md w-full rounded-lg p-8 text-center"
        style={{ background: brand.cremaCard, border: `1px solid ${brand.border}` }}
      >
        <h1 className="font-display text-xl font-semibold" style={{ color: brand.ciruela }}>
          Sin acceso
        </h1>
        <p className="text-sm mt-3" style={{ color: brand.carbonMuted }}>
          {message}
        </p>
        <button
          type="button"
          onClick={onBack}
          className="mt-6 text-sm font-semibold"
          style={{ color: brand.ciruela }}
        >
          Volver al acceso del portal
        </button>
      </div>
    </div>
  );
}

function LoadingScreen() {
  return (
    <div className="min-h-screen flex items-center justify-center" style={{ background: brand.crema }}>
      <p className="text-sm" style={{ color: brand.carbonMuted }}>
        Cargando…
      </p>
    </div>
  );
}

export default function App() {
  const [user, setUser] = useState<AppUser | null>(null);
  const [section, setSection] = useState<Section>("dashboard");
  const [booting, setBooting] = useState(isWpEmbedded());
  const [accessDenied, setAccessDenied] = useState<string | null>(null);

  useEffect(() => {
    if (!isWpEmbedded()) {
      setBooting(false);
      return;
    }

    let cancelled = false;

    fetchMe()
      .then(u => {
        if (cancelled) return;
        setUser(u);
        setSection(u.tipo === TIPO_PROFESIONAL ? "casos" : "dashboard");
      })
      .catch(err => {
        if (cancelled) return;
        if (err instanceof TerranimaApiError && isAccessDeniedError(err)) {
          setAccessDenied(err.message);
        }
        // 401 / nonce inválido → mostrar login (no bloquear con mensaje de cookies).
      })
      .finally(() => {
        if (!cancelled) setBooting(false);
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const [pendingCount, setPendingCount] = useState(0);
  const [unreadChats, setUnreadChats] = useState(0);
  const [profFocus, setProfFocus] = useState<ProfFocus>({});
  const [profNavTick, setProfNavTick] = useState(0);

  useEffect(() => {
    if (!isWpEmbedded() || !user) return;
    let cancelled = false;
    const load = () => {
      fetchChats()
        .then(list => {
          if (cancelled) return;
          setUnreadChats(list.reduce((n, c) => n + (c.noLeidos || 0), 0));
        })
        .catch(() => {
          /* el badge se actualizará al abrir Chats */
        });
    };
    load();
    const id = window.setInterval(load, 8000);
    const onVis = () => {
      if (!document.hidden) load();
    };
    document.addEventListener("visibilitychange", onVis);
    return () => {
      cancelled = true;
      window.clearInterval(id);
      document.removeEventListener("visibilitychange", onVis);
    };
  }, [user?.id]);

  const pendingForProf = useMemo(() => {
    if (!user || !isProfesionalTipo(user.tipo) || !user.especialidad) return 0;
    if (isWpEmbedded()) return pendingCount;
    return citasDemoIniciales.filter(
      c => c.profesional === user.especialidad && c.estado === "pendiente"
    ).length;
  }, [user, pendingCount]);

  const handleLogout = async () => {
    if (isWpEmbedded()) {
      try {
        await logout();
      } catch {
        // Si falla el endpoint, limpiamos la UI igualmente.
      }
    }
    setUser(null);
    setSection("dashboard");
    setAccessDenied(null);
    setUnreadChats(0);
    setPendingCount(0);
  };

  if (booting) {
    return <LoadingScreen />;
  }

  if (accessDenied) {
    return (
      <AccessDenied
        message={accessDenied}
        onBack={handleLogout}
      />
    );
  }

  if (!user) {
    return (
      <LoginPage
        onLogin={u => {
          setUser(u);
          setSection(u.tipo === TIPO_PROFESIONAL ? "casos" : "dashboard");
          setUnreadChats(0);
        }}
      />
    );
  }

  const isProf = isProfesionalTipo(user.tipo);
  const especialidad = (user.especialidad ?? "Educación canina") as Especialidad;

  const goSection = (s: Section) => {
    setProfFocus({});
    setSection(s);
    setProfNavTick(t => t + 1);
  };

  const goProfAction = (s: "chat" | "informes" | "citas", focus: ProfFocus) => {
    setProfFocus(focus);
    setSection(s);
  };

  return (
    <>
      <Toaster position="top-center" richColors closeButton />
      <MainLayout
        user={user}
        activeSection={section === "urgencias" ? "chat" : section}
        onNavigate={goSection}
        onLogout={handleLogout}
        pendingCitas={isProf ? pendingForProf : 0}
        unreadChats={unreadChats}
      >
        {!isProf && section === "dashboard" && (
          <DashboardPage
            onNavigate={s => setSection(s)}
            userName={user.name}
            numeroSocio={user.numeroSocio}
            dogcafePendienteAsignacion={user.dogcafePendienteAsignacion}
            dogcafeGrupoNombre={user.dogcafeGrupoNombre}
          />
        )}
        {!isProf && section === "perfil" && <PerfilPage role={user.role} />}
        {!isProf && section === "citas" && (
          <CitasPage dogcafePendienteAsignacion={user.dogcafePendienteAsignacion} />
        )}
        {!isProf && section === "informes" && <InformesPage mode="familia" />}
        {!isProf && section === "chat" && (
          <ChatPage
            onUnreadChange={setUnreadChats}
            onComunicarEmergencia={() => setSection("urgencias")}
          />
        )}
        {!isProf && section === "urgencias" && (
          <UrgenciasPage onBack={() => setSection("chat")} />
        )}

        {isProf && section === "casos" && (
          <ProfCasosPage
            key={`casos-${profNavTick}`}
            especialidad={especialidad}
            profesionalNombre={user.name}
            onAction={goProfAction}
          />
        )}
        {isProf && section === "citas" && (
          <ProfCitasPage
            key={`citas-${profNavTick}`}
            especialidad={especialidad}
            profesionalNombre={user.name}
            onPendingCountChange={setPendingCount}
            focus={profFocus}
          />
        )}
        {isProf && section === "informes" && (
          <InformesPage
            key={`docs-${profNavTick}`}
            mode="profesional"
            initialFamiliaId={profFocus.familiaId}
            initialAnimal={profFocus.animalNombre}
            especialidad={especialidad}
          />
        )}
        {isProf && section === "chat" && (
          <ProfChatPage
            key={`chat-${profNavTick}`}
            especialidad={especialidad}
            profesionalNombre={user.name}
            focus={profFocus}
            onUnreadChange={setUnreadChats}
          />
        )}
      </MainLayout>
    </>
  );
}
