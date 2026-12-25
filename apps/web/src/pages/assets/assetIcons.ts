import { Car, Laptop, Wrench, Zap, type LucideIcon } from 'lucide-react';
import type { AssetKind } from '../../lib/assets';

export const assetIcon: Record<AssetKind, LucideIcon> = {
  equipment: Zap,
  vehicle: Car,
  tool: Wrench,
  it: Laptop,
};
