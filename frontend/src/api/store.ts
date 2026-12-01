import { useQuery } from '@tanstack/react-query'
import api from './client'

/**
 * Profil toko dari /store-profile. Dipakai halaman publik: FAQ,
 * kebijakan refund, syarat & ketentuan, dan kontak.
 */
export interface StoreProfile {
  name: string
  tagline: string
  email: string
  phone: string
  whatsapp: string
  address: string
  hours: string
  refund_days: number
}

export const STORE_FALLBACK: StoreProfile = {
  name: "Edi's Journal Store",
  tagline: 'Toko buku, alat tulis & merchandise online.',
  email: '',
  phone: '',
  whatsapp: '',
  address: '',
  hours: 'Senin–Sabtu, 08.00–17.00 WIB',
  refund_days: 7,
}

export async function fetchStoreProfile(): Promise<StoreProfile> {
  const { data } = await api.get<{ data: StoreProfile }>('/store-profile')
  return { ...STORE_FALLBACK, ...data.data }
}

export function useStoreProfile() {
  return useQuery({
    queryKey: ['store-profile'],
    queryFn: fetchStoreProfile,
    staleTime: 5 * 60 * 1000,
    placeholderData: STORE_FALLBACK,
  })
}
