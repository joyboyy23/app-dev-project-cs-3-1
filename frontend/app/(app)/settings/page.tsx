"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQueryClient } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Input } from "@/components/ui/Input";
import { Modal } from "@/components/ui/Modal";
import { SectionLabel } from "@/components/ui/SectionLabel";
import {
  changePassword,
  deleteAccount,
  logout,
  updateProfile,
} from "@/lib/api/auth";
import { ApiError, applyApiFieldErrors } from "@/lib/api/client";
import { AUTH_QUERY_KEY, useAuth } from "@/lib/auth";

const nameSchema = z.object({
  name: z.string().min(1, "Name is required").max(255),
});

const passwordSchema = z
  .object({
    current_password: z.string().min(1, "Current password is required"),
    new_password: z.string().min(8, "Password must be at least 8 characters"),
    confirm_password: z.string().min(1, "Confirm your new password"),
  })
  .refine((v) => v.new_password === v.confirm_password, {
    message: "Passwords do not match",
    path: ["confirm_password"],
  });

type NameValues = z.infer<typeof nameSchema>;
type PasswordValues = z.infer<typeof passwordSchema>;

export default function SettingsPage() {
  const { data: user } = useAuth();
  const queryClient = useQueryClient();
  const router = useRouter();
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deletePassword, setDeletePassword] = useState("");
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const nameForm = useForm<NameValues>({
    resolver: zodResolver(nameSchema),
    values: { name: user?.name ?? "" },
  });

  const passwordForm = useForm<PasswordValues>({
    resolver: zodResolver(passwordSchema),
    defaultValues: {
      current_password: "",
      new_password: "",
      confirm_password: "",
    },
  });

  const onSaveName = nameForm.handleSubmit(async (values) => {
    try {
      const updated = await updateProfile(values);
      queryClient.setQueryData(AUTH_QUERY_KEY, updated);
      toast.success("Name updated");
    } catch (err) {
      if (err instanceof ApiError && err.fields) {
        applyApiFieldErrors(nameForm.setError, err.fields);
      } else {
        toast.error("Could not update name");
      }
    }
  });

  const onSavePassword = passwordForm.handleSubmit(async (values) => {
    try {
      await changePassword({
        current_password: values.current_password,
        new_password: values.new_password,
      });
      passwordForm.reset();
      toast.success("Password updated");
    } catch (err) {
      if (err instanceof ApiError && err.fields) {
        applyApiFieldErrors(passwordForm.setError, err.fields);
      } else if (err instanceof ApiError) {
        toast.error(err.message);
      } else {
        toast.error("Could not update password");
      }
    }
  });

  const onLogout = async () => {
    try {
      await logout();
    } catch {
      // ignore
    }
    queryClient.clear();
    router.replace("/login");
  };

  const onDelete = async () => {
    setDeleteError(null);
    setDeleting(true);
    try {
      await deleteAccount({ password: deletePassword });
      queryClient.clear();
      toast.success("Account deleted");
      router.replace("/signup");
    } catch (err) {
      if (err instanceof ApiError) {
        setDeleteError(err.message);
      } else {
        setDeleteError("Could not delete account");
      }
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="mx-auto max-w-xl space-y-6">
      <div>
        <h1 className="text-2xl font-semibold text-text">Settings</h1>
        <p className="mt-1 text-sm text-text-muted">
          Keep your account details up to date.
        </p>
      </div>

      <Card className="space-y-4">
        <SectionLabel>Profile</SectionLabel>
        <form className="space-y-4" onSubmit={onSaveName}>
          <Input
            label="Name"
            error={nameForm.formState.errors.name?.message}
            {...nameForm.register("name")}
          />
          <Input label="Email" value={user?.email ?? ""} disabled />
          <Button type="submit" loading={nameForm.formState.isSubmitting}>
            Save name
          </Button>
        </form>
      </Card>

      <Card className="space-y-4">
        <SectionLabel>Password</SectionLabel>
        <form className="space-y-4" onSubmit={onSavePassword}>
          <Input
            label="Current password"
            type="password"
            autoComplete="current-password"
            error={passwordForm.formState.errors.current_password?.message}
            {...passwordForm.register("current_password")}
          />
          <Input
            label="New password"
            type="password"
            autoComplete="new-password"
            error={passwordForm.formState.errors.new_password?.message}
            {...passwordForm.register("new_password")}
          />
          <Input
            label="Confirm new password"
            type="password"
            autoComplete="new-password"
            error={passwordForm.formState.errors.confirm_password?.message}
            {...passwordForm.register("confirm_password")}
          />
          <Button type="submit" loading={passwordForm.formState.isSubmitting}>
            Change password
          </Button>
        </form>
      </Card>

      <Card className="space-y-3">
        <SectionLabel>Session</SectionLabel>
        <Button variant="secondary" onClick={() => void onLogout()}>
          Logout
        </Button>
      </Card>

      <Card className="space-y-3 border-expense/30">
        <SectionLabel>Danger zone</SectionLabel>
        <p className="text-sm text-text-muted">
          Deleting your account removes your data permanently.
        </p>
        <Button variant="danger" onClick={() => setDeleteOpen(true)}>
          Delete account
        </Button>
      </Card>

      <Modal
        open={deleteOpen}
        onClose={() => setDeleteOpen(false)}
        title="Delete account"
      >
        <div className="space-y-4">
          <p className="text-sm text-text-muted">
            Type your password to confirm. This cannot be undone.
          </p>
          <Input
            label="Password"
            type="password"
            value={deletePassword}
            onChange={(e) => setDeletePassword(e.target.value)}
            error={deleteError ?? undefined}
          />
          <Button
            variant="danger"
            className="w-full"
            loading={deleting}
            disabled={!deletePassword}
            onClick={() => void onDelete()}
          >
            Delete forever
          </Button>
        </div>
      </Modal>
    </div>
  );
}
