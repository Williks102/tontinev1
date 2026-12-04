import { useQueryClient } from "@tanstack/react-query";
import { useRouter } from "expo-router";
import { useState } from "react";
import { ScrollView, Text, View } from "react-native";

import { Button } from "@/components/ui/Button";
import { ActionBar, Chip } from "@/components/ui/Surface";
import { TextField } from "@/components/ui/TextField";
import { formatFcfa } from "@/lib/format";
import { ApiError } from "@/services/api";
import { createCard } from "@/services/cards";

const DURATIONS = [30, 60, 90];

export default function NewCard() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [title, setTitle] = useState("");
  const [daily, setDaily] = useState("");
  const [days, setDays] = useState("30");
  const [error, setError] = useState<ApiError | string | null>(null);
  const [loading, setLoading] = useState(false);

  const fieldError = (field: string) =>
    error instanceof ApiError ? error.fieldError(field) : undefined;
  const dailyNumber = Number(daily);
  const daysNumber = Number(days);
  const total = dailyNumber * daysNumber;
  const ready = title.trim().length >= 2 && dailyNumber > 0 && daysNumber >= 2;

  const submit = async () => {
    setError(null);
    setLoading(true);
    try {
      const card = await createCard({
        title: title.trim(),
        daily_amount: dailyNumber,
        total_days: daysNumber,
      });
      await queryClient.invalidateQueries({ queryKey: ["cards"] });
      router.replace({ pathname: "/cards/[id]", params: { id: card.id } });
    } catch (e) {
      setError(e instanceof ApiError ? e : "Une erreur est survenue.");
    } finally {
      setLoading(false);
    }
  };

  return (
    <View className="flex-1 bg-surface">
      <ScrollView
        className="flex-1"
        contentContainerClassName="p-5"
        keyboardShouldPersistTaps="handled"
      >
        <TextField
          label="Nom de la carte"
          value={title}
          onChangeText={setTitle}
          autoCapitalize="sentences"
          placeholder="Ex. : Fêtes de fin d'année"
          error={fieldError("title")}
        />
        <TextField
          label="Montant par jour (FCFA)"
          value={daily}
          onChangeText={(v) => setDaily(v.replace(/\D/g, ""))}
          keyboardType="number-pad"
          placeholder="2000"
          error={fieldError("daily_amount")}
        />
        <TextField
          label="Durée (jours)"
          value={days}
          onChangeText={(v) => setDays(v.replace(/\D/g, ""))}
          keyboardType="number-pad"
          error={fieldError("total_days")}
        />
        <View className="-mt-2 mb-4 flex-row gap-2">
          {DURATIONS.map((d) => (
            <Chip
              key={d}
              label={`${d} jours`}
              selected={days === String(d)}
              onPress={() => setDays(String(d))}
            />
          ))}
        </View>

        {ready ? (
          <View className="mb-5 rounded-xl bg-brand-soft p-4">
            <Text className="text-ink">
              Total cotisé :{" "}
              <Text className="font-semibold">{formatFcfa(total)}</Text>
            </Text>
            <Text className="mt-1 text-ink">
              Au retrait, la plateforme retient une cotisation (
              {formatFcfa(dailyNumber)}) : si vous allez au bout, vous recevrez{" "}
              <Text className="font-semibold">
                {formatFcfa(Math.max(0, total - dailyNumber))}
              </Text>
              . Vous pouvez arrêter la carte à tout moment (même commission).
            </Text>
          </View>
        ) : null}

        {typeof error === "string" ||
        (error instanceof ApiError && !error.errors) ? (
          <Text className="mb-4 text-danger">
            {typeof error === "string" ? error : error.message}
          </Text>
        ) : null}
      </ScrollView>
      <ActionBar>
        <Button
          title="Créer la carte"
          onPress={submit}
          loading={loading}
          disabled={!ready}
        />
      </ActionBar>
    </View>
  );
}
