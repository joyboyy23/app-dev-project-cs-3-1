"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useEffect } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";
import { Modal } from "@/components/ui/Modal";
import { Button } from "@/components/ui/Button";
import { Input } from "@/components/ui/Input";
import { ApiError, applyApiFieldErrors } from "@/lib/api/client";
import {
  createCategory,
  updateCategory,
} from "@/lib/api/categories";
import type { Category } from "@/lib/api/types";
import { CATEGORY_ICON_OPTIONS, categoryIcon } from "@/lib/icons";
import { cn } from "@/lib/cn";

const SWATCHES = [
  "#FF5C7A",
  "#A78BFA",
  "#FFC25C",
  "#22C1DC",
  "#7DD8F0",
  "#2DD4A4",
  "#FFFFFF",
];

const schema = z.object({
  name: z.string().min(1, "Name is required").max(255),
  type: z.enum(["expense", "income"]),
  icon: z.string().min(1),
  color: z.string().regex(/^#[0-9A-Fa-f]{6}$/, "Use a hex color like #2DD4A4"),
});

type Values = z.infer<typeof schema>;

export function CategorySheet({
  open,
  onClose,
  category,
  onSaved,
}: {
  open: boolean;
  onClose: () => void;
  category: Category | null;
  onSaved: () => void;
}) {
  const isEdit = Boolean(category);
  const {
    register,
    handleSubmit,
    setValue,
    watch,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: "",
      type: "expense",
      icon: "food",
      color: "#FF5C7A",
    },
  });

  useEffect(() => {
    if (!open) return;
    if (category) {
      reset({
        name: category.name,
        type: category.type,
        icon: category.icon ?? "dots",
        color: category.color,
      });
    } else {
      reset({
        name: "",
        type: "expense",
        icon: "food",
        color: "#FF5C7A",
      });
    }
  }, [open, category, reset]);

  const icon = watch("icon");
  const color = watch("color");
  const type = watch("type");

  const onSubmit = handleSubmit(async (values) => {
    try {
      if (isEdit && category) {
        await updateCategory(category.id, {
          name: values.name,
          icon: values.icon,
          color: values.color,
        });
      } else {
        await createCategory(values);
      }
      onSaved();
      onClose();
    } catch (err) {
      if (err instanceof ApiError && err.fields) {
        applyApiFieldErrors(setError, err.fields);
      }
    }
  });

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={isEdit ? "Edit category" : "Add category"}
    >
      <form className="space-y-4" onSubmit={onSubmit}>
        <Input label="Name" error={errors.name?.message} {...register("name")} />

        {!isEdit ? (
          <div>
            <p className="mb-1.5 text-sm text-text-muted">Type</p>
            <div className="flex gap-2">
              {(["expense", "income"] as const).map((t) => (
                <button
                  key={t}
                  type="button"
                  onClick={() => setValue("type", t)}
                  className={cn(
                    "flex-1 rounded-xl border px-3 py-2 text-sm capitalize",
                    type === t
                      ? "border-primary bg-primary-soft text-primary"
                      : "border-border text-text-muted",
                  )}
                >
                  {t}
                </button>
              ))}
            </div>
          </div>
        ) : null}

        <div>
          <p className="mb-1.5 text-sm text-text-muted">Color</p>
          <div className="flex flex-wrap gap-2">
            {SWATCHES.map((swatch) => (
              <button
                key={swatch}
                type="button"
                aria-label={`Color ${swatch}`}
                onClick={() => setValue("color", swatch)}
                className={cn(
                  "h-8 w-8 rounded-full border-2",
                  color.toLowerCase() === swatch.toLowerCase()
                    ? "border-primary"
                    : "border-transparent",
                )}
                style={{ backgroundColor: swatch }}
              />
            ))}
          </div>
          <Input
            className="mt-3"
            label="Hex"
            error={errors.color?.message}
            {...register("color")}
          />
        </div>

        <div>
          <p className="mb-1.5 text-sm text-text-muted">Icon</p>
          <div className="grid grid-cols-4 gap-2">
            {CATEGORY_ICON_OPTIONS.map((key) => {
              const Icon = categoryIcon(key);
              return (
                <button
                  key={key}
                  type="button"
                  onClick={() => setValue("icon", key)}
                  className={cn(
                    "flex items-center justify-center rounded-xl border p-3",
                    icon === key
                      ? "border-primary bg-primary-soft text-primary"
                      : "border-border text-text-muted",
                  )}
                  aria-label={key}
                >
                  <Icon className="h-5 w-5" />
                </button>
              );
            })}
          </div>
        </div>

        <Button type="submit" className="w-full" loading={isSubmitting}>
          {isEdit ? "Save changes" : "Create category"}
        </Button>
      </form>
    </Modal>
  );
}
