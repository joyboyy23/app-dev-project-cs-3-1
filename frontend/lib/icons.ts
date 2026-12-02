import {
  Circle,
  Utensils,
  Car,
  Receipt,
  ShoppingBag,
  MoreHorizontal,
  Wallet,
  Gift,
  Coins,
  Bus,
  Briefcase,
  PlusCircle,
  type LucideIcon,
} from "lucide-react";

const MAP: Record<string, LucideIcon> = {
  food: Utensils,
  utensils: Utensils,
  car: Car,
  bus: Bus,
  transport: Car,
  receipt: Receipt,
  bag: ShoppingBag,
  "shopping-bag": ShoppingBag,
  dots: MoreHorizontal,
  circle: Circle,
  wallet: Wallet,
  gift: Gift,
  coins: Coins,
  briefcase: Briefcase,
  "plus-circle": PlusCircle,
};

export const CATEGORY_ICON_OPTIONS = [
  "food",
  "car",
  "receipt",
  "bag",
  "dots",
  "wallet",
  "gift",
  "coins",
] as const;

export function categoryIcon(name: string | null | undefined): LucideIcon {
  if (!name) return Circle;
  return MAP[name] ?? Circle;
}

export function canArchiveCategory(category: {
  type: string;
  name: string;
}): boolean {
  return !(category.type === "expense" && category.name === "Others");
}
