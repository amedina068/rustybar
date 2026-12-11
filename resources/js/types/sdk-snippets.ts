// The shape of resources/data/sdk-snippets.json after App\Support\SdkSnippets
// replaced the placeholders with the values of a project.

export type SdkStep = {
    title: string;
    language: string;
    code: string;
};

export type SdkSnippet = {
    id: string;
    label: string;
    package: string;
    note?: string;
    steps: SdkStep[];
};

export type SdkGroup = {
    id: string;
    label: string;
    summary: string;
    snippets: SdkSnippet[];
};

export type TestEvent = {
    title: string;
    description: string;
    language: string;
    code: string;
};

export type ProjectConnection = {
    id: number;
    name: string;
    slug: string;
    dsn: string | null;
    rollbar_endpoint: string;
    rollbar_access_token: string | null;
};

export type FirstEvent = {
    issue_id: number;
    title: string | null;
    // UTC, for example "2026-12-11 10:00:00".
    received_at: string;
};
