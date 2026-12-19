import { useEffect, useState } from 'react';
import { api } from './api';
import type { Plan, ServerGroup } from './types';

// 套餐和权限组在多个页面用到，页面内存缓存一份，避免反复请求

let plansPromise: Promise<Plan[]> | null = null;
let groupsPromise: Promise<ServerGroup[]> | null = null;

export function loadPlans(force = false): Promise<Plan[]> {
  if (!plansPromise || force) {
    plansPromise = api.get<{ data: Plan[] }>('/plan/fetch').then((r) => r.data ?? []).catch((e) => {
      plansPromise = null;
      throw e;
    });
  }
  return plansPromise;
}

export function loadGroups(force = false): Promise<ServerGroup[]> {
  if (!groupsPromise || force) {
    groupsPromise = api.get<{ data: ServerGroup[] }>('/server/group/fetch').then((r) => r.data ?? []).catch((e) => {
      groupsPromise = null;
      throw e;
    });
  }
  return groupsPromise;
}

export function usePlans(): Plan[] {
  const [plans, setPlans] = useState<Plan[]>([]);
  useEffect(() => {
    let alive = true;
    loadPlans().then((p) => alive && setPlans(p)).catch(() => undefined);
    return () => {
      alive = false;
    };
  }, []);
  return plans;
}

export function useGroups(): ServerGroup[] {
  const [groups, setGroups] = useState<ServerGroup[]>([]);
  useEffect(() => {
    let alive = true;
    loadGroups().then((g) => alive && setGroups(g)).catch(() => undefined);
    return () => {
      alive = false;
    };
  }, []);
  return groups;
}
