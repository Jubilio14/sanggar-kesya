export type User = {
    ulid: string;
    is_superadmin: boolean;
    is_active: boolean;
    name: string;
    username: string;
    avatar?: string;
};

export type Auth = {
    user: User;
};
