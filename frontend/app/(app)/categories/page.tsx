"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Archive, ArchiveRestore, Plus } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { CategorySheet } from "@/components/CategorySheet";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/EmptyState";
import { SectionLabel } from "@/components/ui/SectionLabel";
import { Skeleton } from "@/components/ui/Skeleton";
import {
  archiveCategory,
  listCategories,
  unarchiveCategory,
} from "@/lib/api/categories";
import type { Category } from "@/lib/api/types";
import { canArchiveCategory, categoryIcon } from "@/lib/icons";
import { cn } from "@/lib/cn";

export default function CategoriesPage() {
  const queryClient = useQueryClient();
  const [showArchived, setShowArchived] = useState(false);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [editing, setEditing] = useState<Category | null>(null);

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ["categories", { include_archived: showArchived }],
    queryFn: () => listCategories({ include_archived: showArchived }),
  });

  const invalidate = () =>
    queryClient.invalidateQueries({ queryKey: ["categories"] });

  const archiveMut = useMutation({
    mutationFn: archiveCategory,
    onSuccess: () => {
      toast.success("Category archived");
      invalidate();
    },
    onError: () => toast.error("Could not archive category"),
  });

  const unarchiveMut = useMutation({
    mutationFn: unarchiveCategory,
    onSuccess: () => {
      toast.success("Category restored");
      invalidate();
    },
    onError: () => toast.error("Could not restore category"),
  });

  const expenses = (data ?? []).filter((c) => c.type === "expense");
  const incomes = (data ?? []).filter((c) => c.type === "income");

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-text">Categories</h1>
          <p className="mt-1 text-sm text-text-muted">
            Organize how you track spending and income.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <label className="flex items-center gap-2 text-sm text-text-muted">
            <input
              type="checkbox"
              checked={showArchived}
              onChange={(e) => setShowArchived(e.target.checked)}
              className="rounded border-border"
            />
            Show archived
          </label>
          <Button
            onClick={() => {
              setEditing(null);
              setSheetOpen(true);
            }}
          >
            <Plus className="h-4 w-4" />
            Add
          </Button>
        </div>
      </div>

      {isLoading ? (
        <div className="space-y-3">
          <Skeleton className="h-16 w-full" />
          <Skeleton className="h-16 w-full" />
        </div>
      ) : isError ? (
        <EmptyState
          title="Couldn’t load categories"
          description="Check your connection and try again."
          action={
            <Button variant="secondary" onClick={() => refetch()}>
              Retry
            </Button>
          }
        />
      ) : (data?.length ?? 0) === 0 ? (
        <EmptyState
          title="No categories yet"
          description="Add a category to start organizing your transactions."
          action={
            <Button
              onClick={() => {
                setEditing(null);
                setSheetOpen(true);
              }}
            >
              Add category
            </Button>
          }
        />
      ) : (
        <div className="space-y-8">
          <CategoryGroup
            label="Expense"
            items={expenses}
            onEdit={(c) => {
              setEditing(c);
              setSheetOpen(true);
            }}
            onArchive={(id) => archiveMut.mutate(id)}
            onUnarchive={(id) => unarchiveMut.mutate(id)}
          />
          <CategoryGroup
            label="Income"
            items={incomes}
            onEdit={(c) => {
              setEditing(c);
              setSheetOpen(true);
            }}
            onArchive={(id) => archiveMut.mutate(id)}
            onUnarchive={(id) => unarchiveMut.mutate(id)}
          />
        </div>
      )}

      <CategorySheet
        open={sheetOpen}
        onClose={() => setSheetOpen(false)}
        category={editing}
        onSaved={invalidate}
      />
    </div>
  );
}

function CategoryGroup({
  label,
  items,
  onEdit,
  onArchive,
  onUnarchive,
}: {
  label: string;
  items: Category[];
  onEdit: (c: Category) => void;
  onArchive: (id: string) => void;
  onUnarchive: (id: string) => void;
}) {
  if (items.length === 0) return null;

  return (
    <section className="space-y-3">
      <SectionLabel>{label}</SectionLabel>
      <div className="space-y-2">
        {items.map((category) => {
          const Icon = categoryIcon(category.icon);
          const archived = Boolean(category.archived_at);
          return (
            <Card
              key={category.id}
              className="flex items-center gap-3 p-3 md:p-4"
            >
              <div
                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                style={{ backgroundColor: `${category.color}22`, color: category.color }}
              >
                <Icon className="h-5 w-5" />
              </div>
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <p className="truncate font-medium text-text">
                    {category.name}
                  </p>
                  {archived ? (
                    <span className="rounded-md bg-surface px-1.5 py-0.5 text-[10px] tracking-wide text-text-muted uppercase">
                      Archived
                    </span>
                  ) : null}
                </div>
              </div>
              <div className="flex items-center gap-1">
                <button
                  type="button"
                  aria-label={`Edit ${category.name}`}
                  onClick={() => onEdit(category)}
                  className="rounded-lg p-2 text-text-muted hover:bg-surface hover:text-text"
                >
                  <Pencil className="h-4 w-4" />
                </button>
                {archived ? (
                  <button
                    type="button"
                    aria-label={`Unarchive ${category.name}`}
                    onClick={() => onUnarchive(category.id)}
                    className="rounded-lg p-2 text-text-muted hover:bg-surface hover:text-primary"
                  >
                    <ArchiveRestore className="h-4 w-4" />
                  </button>
                ) : canArchiveCategory(category) ? (
                  <button
                    type="button"
                    aria-label={`Archive ${category.name}`}
                    onClick={() => onArchive(category.id)}
                    className={cn(
                      "rounded-lg p-2 text-text-muted hover:bg-surface hover:text-expense",
                    )}
                  >
                    <Archive className="h-4 w-4" />
                  </button>
                ) : null}
              </div>
            </Card>
          );
        })}
      </div>
    </section>
  );
}
