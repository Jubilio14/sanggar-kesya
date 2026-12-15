export type User = {
    id: number;
    ulid: string;
    is_superadmin: boolean;
    is_active: boolean;
    name: string;
    username: string;
    avatar?: string;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};
