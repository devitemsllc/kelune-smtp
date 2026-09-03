import { api, unwrapData } from '../client';
import type { Connection, DashboardData, EmailLog, Paginated, SettingsPayload } from '../../types';

export async function fetchDashboard(range: number): Promise<DashboardData> {
  return unwrapData(api.get(`/dashboard`, { params: { range } }));
}

export async function fetchConnections(params: Record<string, unknown>): Promise<Paginated<Connection>> {
  const res = await api.get('/connections', { params });
  return res.data as Paginated<Connection>;
}

export async function createConnection(payload: Partial<Connection>): Promise<Connection> {
  return unwrapData(api.post('/connections', payload));
}

export async function updateConnection(id: number, payload: Partial<Connection>): Promise<Connection> {
  return unwrapData(api.put(`/connections/${id}`, payload));
}

export async function deleteConnection(id: number): Promise<void> {
  await unwrapData(api.delete(`/connections/${id}`));
}

export async function bulkConnections(action: string, ids: number[]): Promise<unknown> {
  return unwrapData(api.post('/connections/bulk', { action, ids }));
}

export async function setDefaultConnection(id: number): Promise<Connection> {
  return unwrapData(api.post(`/connections/${id}/default`));
}

export async function fetchLogs(params: Record<string, unknown>): Promise<Paginated<EmailLog>> {
  const res = await api.get('/logs', { params });
  return res.data as Paginated<EmailLog>;
}

export async function fetchLog(id: number): Promise<EmailLog> {
  return unwrapData(api.get(`/logs/${id}`));
}

export async function resendLog(id: number, recipients?: string[]): Promise<unknown> {
  return unwrapData(api.post(`/logs/${id}/resend`, { recipients }));
}

export async function bulkLogs(action: string, ids: number[]): Promise<unknown> {
  return unwrapData(api.post('/logs/bulk', { action, ids }));
}

export async function deleteLog(id: number): Promise<void> {
  await unwrapData(api.delete(`/logs/${id}`));
}

export async function clearLogs(params: Record<string, unknown> = {}): Promise<unknown> {
  return unwrapData(api.delete('/logs', { params }));
}

export async function fetchSettings(): Promise<SettingsPayload> {
  return unwrapData(api.get('/settings'));
}

export async function saveSettings(payload: Record<string, unknown>): Promise<SettingsPayload> {
  return unwrapData(api.post('/settings', payload));
}

export async function sendTestEmail(payload: {
  connection_id: number;
  to: string;
  subject: string;
  body: string;
  is_html: boolean;
}): Promise<unknown> {
  return unwrapData(api.post('/test-email', payload));
}
