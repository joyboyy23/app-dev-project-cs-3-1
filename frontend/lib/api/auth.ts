import { api } from "@/lib/api/client";
import type { User } from "@/lib/api/types";

export function fetchMe() {
  return api.get<User>("/auth/me");
}

export function signup(body: { name: string; email: string; password: string }) {
  return api.post<User>("/auth/signup", body);
}

export function login(body: { email: string; password: string }) {
  return api.post<User>("/auth/login", body);
}

export function logout() {
  return api.post<{ message: string }>("/auth/logout");
}

export function updateProfile(body: { name: string }) {
  return api.patch<User>("/me", body);
}

export function changePassword(body: {
  current_password: string;
  new_password: string;
}) {
  return api.post<{ message: string }>("/me/password", body);
}

export function deleteAccount(body: { password: string }) {
  return api.delete<{ message: string }>("/me", body);
}
