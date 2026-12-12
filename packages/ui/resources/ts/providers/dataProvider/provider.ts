import { DataProvider } from "@refinedev/core";
// import { httpRequest, generateSort, generateFilter } from "./utils";
import { KyInstance } from "ky";
import { httpRequest, readJson } from "./utils/httpRequest";
import { featureApi } from '@/core/feature';

// For support response type
// type ResponseType = 'json' | 'text' | 'blob' | 'formData' | 'arrayBuffer';

class CustomError extends Error {
  constructor(
    name: string,
    message: string,
    public cause?: unknown
  ) {
    super(message);
    this.name = name;
    // this.cause = cause;
  }
}

type MethodTypes = "get" | "delete" | "head" | "options";
type MethodTypesWithBody = "post" | "put" | "patch";
type MethodCommons = "get" | "post" | "put" | "patch";

const buildQueryParams = (
  pagination?: {
    mode?: "server" | "client" | "off";
    currentPage?: any; // number | { cursor: string };
    pageSize?: number;
    meta?: Record<string, any>;
  },
  filters?: any[],
  sorters?: any[],
  searchParams?: Record<string, any>,
  q?: string,
  select?: string | string[],
  mode?: string,
) => {
  const withPagination = pagination && pagination.mode !== "off";
  const query: Record<string, any> = {
    mode: withPagination ? mode : "all",
    ...(searchParams ?? {})
  };

  if(withPagination){
    // 1. Support cursor pagination (cursor passed via meta or searchParams)
    const cursor = 
      pagination?.currentPage?.cursor ?? 
      pagination?.meta?.cursor ?? 
      searchParams?.cursor;

    if (cursor) {
      query.cursor = cursor;
    } else if (mode !== "all") {
      query.page = pagination?.currentPage ?? 1;
    }
    // query.page = pagination.currentPage ?? 1;

    query.perPage = pagination.pageSize ?? 10;
  }

  if(q) query.q = q;

  if(select){
    query.select = Array.isArray(select) 
      ? select.join(',') 
      : select; // select?.length ? select.replace(/ /g, '') : '';
  }

  // 2. Format filters
  filters?.forEach(filter => {
    if(
      !filter?.field ||
      filter?.value == null ||
      filter?.value === ''
    ){
      return;
    }
    query[`filter[${filter.field}]`] = filter.value;
  });

  // 3. Format sorters
  if(sorters?.length){
    query.sort = sorters.map(item => 
      item.order === "desc"
        ? '-' + item.field
        : item.field
    )
    .join(",");
  }

  // Option: Clean out undefined/null/empty keys for Ky
  for (const key in query) {
    if (query[key] == null) {
      delete query[key];
    }
  }

  return query;
};

const parseApiResponse = (
  response: any,
  paginationOff: boolean
) => {
  // Success is determined by the HTTP status (ky throws on non-2xx via the
  // beforeError hook). This guard only covers a 2xx body carrying an error.
  if(response?.error){
    throw new CustomError(
      "ApiError",
      response.error.message || featureApi.translate("error.unspecific"),
      response
    );
  }

  if(paginationOff){
    return response ?? { data: null };
  }

  const data = response?.data ?? [];

  return {
    ...response,
    data,
    total: response?.meta?.total ?? data.length ?? 0,
  };
};

export const dataProvider = (
  apiUrl: string,
  httpClient: KyInstance = httpRequest as unknown as KyInstance
): DataProvider => ({
  getList: async ({ 
    resource, 
    pagination, // : { currentPage = 1, pageSize = 10, mode = "server" } = {}, 
    filters, 
    sorters, 
    meta: { method, queryContext, searchParams, q, select, mode, ...requestOptions } = {}
  }) => {
    const response: any = await httpRequest(resource, {
      method: (method as MethodCommons) ?? "get",
      signal: queryContext?.signal,
      ...requestOptions,
      searchParams: buildQueryParams(
        pagination,
        filters,
        sorters,
        searchParams,
        q,
        select,
        mode
      ),
    }).json();

    return parseApiResponse(response, pagination?.mode === "off");
  },

  // getMany: async ({ 
  //   resource, 
  //   ids, 
  //   meta: { method, queryContext, searchParams, ...requestOptions } = {}
  // }) => {
  //   try {
  //     const response: any = await httpClient(
  //       resource, 
  //       { 
  //         ...requestOptions,
  //         method: (method as MethodTypes) ?? "get",
  //         signal: queryContext?.signal, 
  //         searchParams: { ...searchParams, id: ids }, 
  //       }
  //     )
  //     .json();
      
  //     if(!response?.error){
  //       return response;
  //     }

  //     throw new CustomError(
  //       'ReadError', 
  //       response?.error?.message || featureApi.translate('error.unspecific'),
  //       response
  //     );
  //   } catch(err){
  //     throw err;
  //   }
  // },

  create: async ({ 
    resource, 
    variables, 
    meta: { method, body, ...requestOptions } = {}
  }) => {
    const requestMethod = (method as MethodCommons) ?? "post"; // MethodTypesWithBody | MethodCommons

    const response: any = await httpClient(
      resource,
      {
        ...requestOptions,
        method: requestMethod,
        body,
        json: requestMethod === 'get' || body ? undefined : variables,
      }
    ).json(); // [responseType as ResponseType || "json"](); // For Support response type

    // console.log('create response:', response);

    if(response?.error){
      throw new CustomError(
        'CreateError',
        response.error.message || featureApi.translate('error.unspecific'),
        response
      );
    }

    return response ?? { data: null };
    // Error normalization (disabled — errors propagate unchanged):
    // throw {
    //   message: err?.message || featureApi.translate('error.unspecific'),
    //   statusCode: err?.statusCode || 500,
    //   errors: err?.data?.errors || {}
    // };
  },

  update: async ({ 
    resource, 
    id, 
    variables, 
    meta: { method, ...requestOptions } = {}
  }) => {
    const response: any = await httpClient(
      resource + (id ? '/' + id : ''),
      {
        ...requestOptions,
        method: (method as MethodTypesWithBody) ?? "put",
        json: variables,
      }
    ).json();

    // console.log('update response:', response);

    if(response?.error){
      throw new CustomError(
        'UpdateError',
        response.error.message || featureApi.translate('error.unspecific'),
        response
      );
    }

    return response ?? { data: null };
  },

  getOne: async ({ 
    resource, 
    id, 
    meta: { method, queryContext, ...requestOptions } = {}
  }) => {
    const response: any = await httpClient(
      resource + (id ? '/' + id : ''),
      { 
        ...requestOptions,
        method: (method as MethodTypes) ?? "get",
        signal: queryContext?.signal,
      }
    ).json();

    if(response?.error){
      throw new CustomError(
        'ReadError',
        response.error.message || featureApi.translate('error.unspecific'),
        response
      );
    }

    return response ?? { data: null };
  },
  
  deleteOne: async ({ 
    resource, 
    id, 
    variables, 
    meta: { method, ...requestOptions } = {}
  }) => {
    // Deletes return 204 No Content — readJson tolerates the empty body.
    const response: any = await readJson(httpClient(
      resource + "/" + id,
      {
        ...requestOptions,
        method: (method as MethodTypesWithBody) ?? "delete",
        json: variables,
      }
    ));

    if(response?.error){
      throw new CustomError(
        'DeleteError',
        response.error.message || featureApi.translate('error.unspecific'),
        response
      );
    }

    return response ?? { data: { id } };
  },

  deleteMany: async ({ 
    resource, 
    ids, 
    meta: { method, ...requestOptions } = {}
    // variables
  }) => {
    // Deletes return 204 No Content — readJson tolerates the empty body.
    const response: any = await readJson(httpClient(
      resource,
      {
        ...requestOptions,
        method: (method as MethodTypesWithBody) ?? "delete",
        json: { ids },
      },
    ));

    if(response?.error){
      throw new CustomError(
        'DeleteManyError',
        response.error.message || featureApi.translate('error.unspecific'),
        response
      );
    }

    return response ?? { data: ids };
  },

  getApiUrl: () => apiUrl,

  custom: async ({
    url,
    method,
    payload,
    headers,
    filters,
    sorters,
    meta: {
      queryContext,
      searchParams,
      q,
      select,
      mode,
      pagination, // : { currentPage = 1, pageSize = 10, mode = "server" } = {},
      ...requestOptions
    } = {},
  }) => {
    // Custom calls may hit 204 endpoints (e.g. avatar delete) — use readJson.
    const response: any = await readJson(httpRequest(url, {
      method: (method as MethodCommons) ?? "get",
      headers,
      json: payload,
      signal: queryContext?.signal,
      ...requestOptions,
      searchParams: buildQueryParams(
        pagination,
        filters,
        sorters,
        searchParams,
        q,
        select,
        mode
      ),
    }));

    return parseApiResponse(response, pagination?.mode === "off");
  },
});
