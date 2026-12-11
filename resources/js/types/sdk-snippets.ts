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
    rollbar: {
        // For rollbar-php, rollbar-laravel and pyrollbar: <app url>/api/1/
        endpoint: string;
        // For rollbar.js: <app url>/api/1/item/
        item_url: string;
        access_token: string | null;
        // True when only an owner or an admin can see the token.
        access_token_masked?: boolean;
    };
};

export type FirstEvent = {
    issue_id: number;
    issue_url: string;
    title: string | null;
    // UTC, for example "2026-12-11 10:00:00".
    received_at: string;
};
