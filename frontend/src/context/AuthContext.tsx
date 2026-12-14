import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, session, UNAUTHORIZED_EVENT } from '../lib/api';
import { clearCache } from '../lib/query';
import { hasCapability, type Capability } from '../lib/permissions';
import { releasePopup } from '../lib/releases';

export type User = {
  id: number;
  name: string;
  last_name: string;
  username: string;
  email: string;
  personal_email: string;
  legajo: string;
  phone: string;
  photo_url: string | null;
  roles: string[];
  course_ids: number[];
  must_change_password: number;
};

type AuthValue = {
  user: User | null;
  /** Verificando un token guardado al abrir la app. */
  booting: boolean;
  login: (credentials: { username: string; password: string }) => Promise<void>;
  logout: () => void;
  refreshUser: () => Promise<void>;
  can: (capability: Capability) => boolean;
  /** Solo el administrador: rol con el que está viendo la plataforma (vista previa de solo lectura), o null. */
  viewAs: string | null;
  /** Pasa a ver la plataforma como ese rol; null vuelve a la vista normal. */
  setViewAs: (role: string | null) => void;
  /** Puede usar "ver como" (es Administrador de verdad, aunque ahora esté mirando como otro rol). */
  canViewAs: boolean;
  /** Roles reales de la cuenta, sin la vista previa. */
  realRoles: string[] | undefined;
  /** Lo informa el curso seleccionado: si está cerrado, `can` deja de ofrecer las acciones que modifican. */
  setCourseClosed: (closed: boolean) => void;
};

const AuthContext = createContext<AuthValue | null>(null);
const SESSION_NOTICE_KEY = 'spn_auth_message';

/** Mensaje pendiente para mostrar en el login (p. ej. sesión expirada). Se consume al leerlo. */
export function takeSessionNotice(): string {
  const notice = sessionStorage.getItem(SESSION_NOTICE_KEY) || '';
  sessionStorage.removeItem(SESSION_NOTICE_KEY);
  return notice;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [realUser, setUser] = useState<User | null>(null);
  const [viewAs, setViewAsState] = useState<string | null>(() => session.viewAs || null);
  const [booting, setBooting] = useState(Boolean(session.token));
  const [courseClosed, setCourseClosed] = useState(false);

  const canViewAs = Boolean(realUser?.roles.includes('ADMIN'));
  // Con "ver como" activo, toda la interfaz trabaja con los roles del rol elegido (la API hace lo mismo).
  const activeView = canViewAs ? viewAs : null;
  const user = useMemo(() => (realUser && activeView ? { ...realUser, roles: [activeView] } : realUser), [realUser, activeView]);

  const setViewAs = useCallback((role: string | null) => {
    session.viewAs = role ?? '';
    setViewAsState(role);
    clearCache(); // los datos cambian según el rol: se vuelve a pedir todo
  }, []);

  const refreshUser = useCallback(async () => { setUser(await api.get<User>('/me')); }, []);

  useEffect(() => {
    if (!session.token) return;
    // Un 401 ya limpia la sesión; cualquier otro error deja al usuario en el login con el token intacto.
    refreshUser().catch(() => setUser(null)).finally(() => setBooting(false));
  }, [refreshUser]);

  useEffect(() => {
    const onUnauthorized = () => {
      sessionStorage.setItem(SESSION_NOTICE_KEY, 'Tu sesión expiró. Volvé a ingresar.');
      clearCache();
      setUser(null);
    };
    window.addEventListener(UNAUTHORIZED_EVENT, onUnauthorized);
    return () => window.removeEventListener(UNAUTHORIZED_EVENT, onUnauthorized);
  }, []);

  const login = useCallback(async (credentials: { username: string; password: string }) => {
    const result = await api.login(credentials);
    if (!result?.token) throw new Error('El servidor no devolvió una sesión válida.');
    session.token = result.token;
    clearCache();
    await refreshUser();
    releasePopup.arm();
  }, [refreshUser]);

  const logout = useCallback(() => {
    session.clear();
    setViewAsState(null);
    clearCache();
    setUser(null);
  }, []);

  const can = useCallback((capability: Capability) => hasCapability(user?.roles, capability, courseClosed), [user, courseClosed]);

  const value = useMemo(
    () => ({ user, booting, login, logout, refreshUser, can, viewAs: activeView, setViewAs, canViewAs, realRoles: realUser?.roles, setCourseClosed }),
    [user, realUser, booting, login, logout, refreshUser, can, activeView, setViewAs, canViewAs],
  );
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth debe usarse dentro de <AuthProvider>');
  return value;
}
