import { useAuthStore } from '../store/authStore';

export function isAdminRole(roleNom?: string | null): boolean {
  const nom = (roleNom ?? '').trim().toUpperCase();
  return ['ADMIN', 'SUPER ADMIN', 'SUPER_ADMIN', 'ADMINISTRATEUR'].includes(nom);
}

export function useIsAdmin(): boolean {
  const user = useAuthStore(s => s.user);
  return isAdminRole(user?.role?.nom);
}
