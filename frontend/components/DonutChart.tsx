"use client";

import type { DashboardTopCategory } from "@/lib/api/types";

export function buildDonutSlices(categories: DashboardTopCategory[]) {
  const total = categories.reduce((sum, c) => sum + c.amount_cents, 0);
  let offset = 0;
  return categories.map((c) => {
    const value = total === 0 ? 0 : (c.amount_cents * 100) / total;
    const slice = {
      ...c,
      dash: value,
      offset,
    };
    offset += value;
    return slice;
  });
}

export function DonutChart({
  categories,
  centerLabel,
  centerSub,
}: {
  categories: DashboardTopCategory[];
  centerLabel: string;
  centerSub: string;
}) {
  const slices = buildDonutSlices(categories);
  const radius = 15.9155; // circumference ~100 for percent dashes

  return (
    <div className="flex flex-col gap-6 md:flex-row md:items-center">
      <div className="relative mx-auto h-48 w-48 shrink-0">
        <svg viewBox="0 0 42 42" className="-rotate-90 h-full w-full">
          <circle
            cx="21"
            cy="21"
            r={radius}
            fill="transparent"
            stroke="#1F2A3C"
            strokeWidth="6"
          />
          {slices.map((slice) => (
            <circle
              key={`${slice.id ?? "others"}-${slice.name}`}
              cx="21"
              cy="21"
              r={radius}
              fill="transparent"
              stroke={slice.color}
              strokeWidth="6"
              strokeDasharray={`${slice.dash} ${100 - slice.dash}`}
              strokeDashoffset={-slice.offset}
              strokeLinecap="butt"
            />
          ))}
        </svg>
        <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
          <p className="text-2xl font-semibold text-text">{centerLabel}</p>
          <p className="max-w-[7rem] text-xs text-text-muted">{centerSub}</p>
        </div>
      </div>
      <ul className="flex-1 space-y-2">
        {slices.map((slice) => (
          <li
            key={`${slice.id ?? "others"}-${slice.name}-legend`}
            className="flex items-center justify-between gap-3 text-sm"
          >
            <span className="flex items-center gap-2 text-text">
              <span
                className="h-2.5 w-2.5 rounded-full"
                style={{ backgroundColor: slice.color }}
              />
              {slice.name}
            </span>
            <span className="text-text-muted">{slice.percent}%</span>
          </li>
        ))}
      </ul>
    </div>
  );
}
