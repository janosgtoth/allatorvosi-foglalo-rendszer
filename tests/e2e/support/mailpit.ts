import { expect } from '@playwright/test';

/**
 * A Mailpit API-ja (a fejlesztői és az E2E-példány közös tesztpostafiókja). Csak címzett szerint olvas, és soha nem
 * töröl, mert a fejlesztői levelek is itt vannak; a futás saját leveleit a címekben lévő runId választja el.
 */
const api = 'http://127.0.0.1:8025/api/v1';

export type MailpitSummary = {
    ID: string;
    Subject: string;
    To: { Name: string; Address: string }[];
    Created: string;
};

export type MailpitMessage = MailpitSummary & { Text: string; HTML: string };

async function getJson<T>(path: string): Promise<T> {
    const response = await fetch(api + path);

    if (!response.ok) {
        throw new Error(`Mailpit: ${response.status} (${path})`);
    }

    return (await response.json()) as T;
}

/** A címre érkezett levelek, a legújabb elöl. */
export async function messagesTo(address: string): Promise<MailpitSummary[]> {
    const query = encodeURIComponent(`to:"${address}"`);

    return (
        await getJson<{ messages: MailpitSummary[] }>(`/search?query=${query}`)
    ).messages;
}

/** Megvárja a címre érkező, a tárgyban a szöveget tartalmazó levelet, és a teljes levelet adja vissza. */
export async function waitForMessage(
    address: string,
    subjectIncludes: string,
    timeoutMs = 15_000,
): Promise<MailpitMessage> {
    let found: MailpitSummary | undefined;

    await expect
        .poll(
            async () => {
                found = (await messagesTo(address)).find((message) =>
                    message.Subject.includes(subjectIncludes),
                );

                return found !== undefined;
            },
            {
                message: `Levél ide: ${address}, tárgy: „${subjectIncludes}”`,
                timeout: timeoutMs,
            },
        )
        .toBe(true);

    return getJson<MailpitMessage>(`/message/${found!.ID}`);
}

/** A levél szöveges változatából az érkezési link (ArrivalLink::url). */
export function arrivalLinkFrom(message: MailpitMessage): string {
    const link = message.Text.match(
        /https?:\/\/\S+\/erkezes\/[0-9a-f-]{36}\?v=\d+&s=[0-9a-f]+/,
    )?.[0];

    if (link === undefined) {
        throw new Error(`Nincs érkezési link a levélben: ${message.Subject}`);
    }

    return link;
}
