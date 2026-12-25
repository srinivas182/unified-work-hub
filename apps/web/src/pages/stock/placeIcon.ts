import { MapPin, Truck, Warehouse, type LucideIcon } from 'lucide-react';
import type { PlaceKind } from '../../lib/stock';

export const placeIcon: Record<PlaceKind, LucideIcon> = {
  store: Warehouse,
  van: Truck,
  site: MapPin,
};
